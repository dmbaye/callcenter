<?php

namespace App\Services;

use App\Enums\QaCriterionType;
use App\Enums\QaEvaluationStatus;
use App\Models\QaCriterion;
use App\Models\QaEvaluation;
use App\Models\QaScorecard;
use App\Models\QaTopic;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class QaScoringService
{
    /**
     * @throws ValidationException
     */
    public function assertScorecardWeightsValid(QaScorecard $scorecard): void
    {
        $topics = $scorecard->topics()->get();

        if ($topics->isEmpty()) {
            throw ValidationException::withMessages([
                'topics' => __('A scorecard must have at least one topic.'),
            ]);
        }

        $sum = (float) $topics->sum(fn (QaTopic $topic) => (float) $topic->weight_percent);

        if (abs($sum - 100.0) > 0.01) {
            throw ValidationException::withMessages([
                'topics' => __('Topic weights must sum to 100.00%. Current sum: :sum%.', [
                    'sum' => number_format($sum, 2),
                ]),
            ]);
        }

        foreach ($topics as $topic) {
            $criteriaCount = $topic->criteria()->count();
            if ($criteriaCount === 0) {
                throw ValidationException::withMessages([
                    'topics' => __('Each topic must contain at least one criterion (:topic).', [
                        'topic' => $topic->name,
                    ]),
                ]);
            }

            $maxPointsSum = (float) $topic->criteria()->sum('max_points');
            if ($maxPointsSum <= 0) {
                throw ValidationException::withMessages([
                    'topics' => __('Topic criteria max points must be greater than zero (:topic).', [
                        'topic' => $topic->name,
                    ]),
                ]);
            }
        }
    }

    /**
     * @param  array<string, array{score_value?:numeric|string|null,selected_option?:string|null,comment?:string|null,audio_timestamp_start?:int|string|null,audio_timestamp_end?:int|string|null}>  $items
     */
    public function score(QaEvaluation $evaluation, array $items, ?string $generalNotes, bool $submit): QaEvaluation
    {
        $evaluation->loadMissing('scorecard.topics.criteria');
        $result = $this->calculate($evaluation->scorecard, $items, $submit);

        $evaluation->forceFill([
            'total_score' => $result['total_score'],
            'passed' => $result['passed'],
            'auto_failed' => $result['auto_failed'],
            'general_notes' => $this->nullableString($generalNotes),
            'status' => $submit ? QaEvaluationStatus::Submitted : QaEvaluationStatus::Draft,
            'submitted_at' => $submit ? ($evaluation->submitted_at ?? now()) : ($evaluation->submitted_at),
        ])->save();

        $this->syncItems($evaluation, $result['items']);

        return $evaluation->fresh();
    }

    /**
     * @param  array<string, array{score_value?:numeric|string|null,selected_option?:string|null,comment?:string|null,audio_timestamp_start?:int|string|null,audio_timestamp_end?:int|string|null}>  $items
     * @return array{total_score:float,passed:bool,auto_failed:bool,items:Collection<string,array<string,mixed>>}
     */
    public function calculate(QaScorecard $scorecard, array $items, bool $forSubmission = false): array
    {
        $scorecard->loadMissing('topics.criteria');
        $this->assertScorecardWeightsValid($scorecard);

        $allCriteria = $scorecard->topics->flatMap(fn (QaTopic $topic) => $topic->criteria);
        $normalizedItems = collect($items);

        if ($forSubmission) {
            $missing = $allCriteria
                ->pluck('id')
                ->filter(fn (string $id) => ! $normalizedItems->has($id) || $this->isMissingValue($normalizedItems->get($id)))
                ->values();

            if ($missing->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'items' => __('All criteria must be scored before submission.'),
                ]);
            }
        }

        $autoFailed = false;
        $topicScores = [];
        $storedItems = collect();

        foreach ($scorecard->topics as $topic) {
            $topicMax = (float) $topic->criteria->sum('max_points');
            $topicEarned = 0.0;

            foreach ($topic->criteria as $criterion) {
                $payload = $normalizedItems->get($criterion->id, []);
                $result = $this->scoreCriterion($criterion, $payload, $forSubmission);

                if ($result['auto_failed']) {
                    $autoFailed = true;
                }

                $topicEarned += $result['score_value'];
                $storedItems->put($criterion->id, [
                    'criterion_id' => $criterion->id,
                    'score_value' => round($result['score_value'], 2),
                    'selected_option' => $result['selected_option'],
                    'comment' => $this->nullableString($payload['comment'] ?? null),
                    'audio_timestamp_start' => $this->nullableInt($payload['audio_timestamp_start'] ?? null),
                    'audio_timestamp_end' => $this->nullableInt($payload['audio_timestamp_end'] ?? null),
                ]);
            }

            $topicRatio = $topicMax > 0 ? max(0.0, min(1.0, $topicEarned / $topicMax)) : 0.0;
            $topicScores[] = $topicRatio * (float) $topic->weight_percent;
        }

        $totalScore = round(array_sum($topicScores), 2);
        $totalScore = max(0.0, min(100.0, $totalScore));

        if ($autoFailed) {
            // Auto-fail policy: the evaluation fails regardless of weighted score.
            $totalScore = 0.0;
        }

        $passed = ! $autoFailed && $totalScore >= (float) $scorecard->pass_threshold;

        return [
            'total_score' => $totalScore,
            'passed' => $passed,
            'auto_failed' => $autoFailed,
            'items' => $storedItems,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{score_value:float,selected_option:?string,auto_failed:bool}
     */
    private function scoreCriterion(QaCriterion $criterion, array $payload, bool $forSubmission): array
    {
        $maxPoints = (float) $criterion->max_points;
        $selectedOption = $this->nullableString($payload['selected_option'] ?? null);
        $rawValue = $payload['score_value'] ?? null;

        if ($this->isMissingValue($payload)) {
            if ($forSubmission) {
                throw ValidationException::withMessages([
                    "items.{$criterion->id}" => __('This criterion is required.'),
                ]);
            }

            return ['score_value' => 0.0, 'selected_option' => $selectedOption, 'auto_failed' => false];
        }

        $scoreValue = 0.0;
        $autoFailed = false;

        switch ($criterion->type) {
            case QaCriterionType::Boolean:
                $bool = null;
                if (in_array($selectedOption, ['yes', 'no'], true)) {
                    $bool = $selectedOption === 'yes';
                } else {
                    $bool = filter_var($rawValue, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($bool === null && in_array($rawValue, [0, 1, '0', '1'], true)) {
                        $bool = (bool) ((int) $rawValue);
                    }
                }
                if ($bool === null) {
                    throw ValidationException::withMessages([
                        "items.{$criterion->id}" => __('Invalid boolean score for criterion :label.', ['label' => $criterion->label]),
                    ]);
                }
                $scoreValue = $bool ? $maxPoints : 0.0;
                if (! $bool && $criterion->is_auto_fail) {
                    $autoFailed = true;
                }
                $selectedOption = $bool ? 'yes' : 'no';
                break;

            case QaCriterionType::Scale1To5:
                $value = (float) $rawValue;
                if ($value < 1 || $value > 5) {
                    throw ValidationException::withMessages([
                        "items.{$criterion->id}" => __('Scale value must be between 1 and 5 for :label.', ['label' => $criterion->label]),
                    ]);
                }
                $scoreValue = (($value - 1) / 4) * $maxPoints;
                if ($criterion->is_auto_fail && (int) round($value) === 1) {
                    $autoFailed = true;
                }
                $selectedOption = (string) $value;
                break;

            case QaCriterionType::MultipleChoice:
                $options = collect($criterion->options_json ?? []);
                if ($options->isEmpty()) {
                    throw ValidationException::withMessages([
                        "items.{$criterion->id}" => __('Criterion :label has no options configured.', ['label' => $criterion->label]),
                    ]);
                }

                $selected = $options->first(function ($option) use ($selectedOption, $rawValue) {
                    $label = is_array($option) ? (string) ($option['label'] ?? '') : (string) $option;

                    return $label !== '' && ($label === $selectedOption || $label === (string) $rawValue);
                });

                if (! is_array($selected)) {
                    throw ValidationException::withMessages([
                        "items.{$criterion->id}" => __('Invalid option selected for :label.', ['label' => $criterion->label]),
                    ]);
                }

                $selectedOption = (string) ($selected['label'] ?? $selectedOption);
                $points = (float) ($selected['points'] ?? 0);
                $scoreValue = max(0.0, min($maxPoints, $points));
                if ($criterion->is_auto_fail && $scoreValue <= 0.0) {
                    $autoFailed = true;
                }
                break;
        }

        return [
            'score_value' => round(max(0.0, min($maxPoints, $scoreValue)), 2),
            'selected_option' => $selectedOption,
            'auto_failed' => $autoFailed,
        ];
    }

    /**
     * @param  array<string, mixed>  $items
     */
    public function syncItems(QaEvaluation $evaluation, Collection $items): void
    {
        $ids = [];

        foreach ($items as $criterionId => $item) {
            $evaluation->items()->updateOrCreate(
                ['criterion_id' => $criterionId],
                [
                    'team_id' => $evaluation->team_id,
                    'score_value' => $item['score_value'],
                    'selected_option' => $item['selected_option'],
                    'comment' => $item['comment'],
                    'audio_timestamp_start' => $item['audio_timestamp_start'],
                    'audio_timestamp_end' => $item['audio_timestamp_end'],
                ],
            );

            $ids[] = $criterionId;
        }

        if ($ids !== []) {
            $evaluation->items()->whereNotIn('criterion_id', $ids)->delete();
        }
    }

    public function snapshotEvaluation(QaEvaluation $evaluation, bool $submit): void
    {
        $evaluation->forceFill([
            'status' => $submit ? QaEvaluationStatus::Submitted : QaEvaluationStatus::Draft,
            'submitted_at' => $submit ? ($evaluation->submitted_at ?? now()) : null,
        ]);

        if (! $submit) {
            $evaluation->passed = $evaluation->passed;
        }
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function isMissingValue(mixed $payload): bool
    {
        if (! is_array($payload)) {
            return true;
        }

        $score = $payload['score_value'] ?? null;
        $option = $payload['selected_option'] ?? null;

        return ($score === null || $score === '') && ($option === null || $option === '');
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return max(0, (int) $value);
    }
}
