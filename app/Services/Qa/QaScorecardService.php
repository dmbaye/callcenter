<?php

namespace App\Services\Qa;

use App\Enums\QaCriterionType;
use App\Models\QaCriterion;
use App\Models\QaScorecard;
use App\Models\QaTopic;
use App\Models\Team;
use App\Services\QaScoringService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class QaScorecardService
{
    public function __construct(
        private QaScoringService $scoring,
    ) {}

    public function list(Team $team): Collection
    {
        return QaScorecard::query()
            ->where('team_id', $team->id)
            ->with(['topics.criteria'])
            ->withCount(['topics', 'evaluations'])
            ->orderByDesc('is_active')
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn (QaScorecard $scorecard) => $this->payload($scorecard));
    }

    public function create(
        Team $team,
        array $data,
    ): QaScorecard {
        return DB::transaction(function () use ($data, $team): QaScorecard {
            $scorecard = QaScorecard::query()->create([
                'team_id' => $team->id,
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'version' => 1,
                'pass_threshold' => $data['pass_threshold'],
                'notify_supervisor_on_autofail' => (bool) ($data['notify_supervisor_on_autofail'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            $this->syncTopics($scorecard, $data['topics']);
            $this->scoring->assertScorecardWeightsValid(
                $scorecard->fresh('topics.criteria')
            );

            return $scorecard;
        });
    }

    public function update(
        QaScorecard $scorecard,
        array $data,
    ): QaScorecard {
        return DB::transaction(function () use ($scorecard, $data): QaScorecard {
            $hasSubmitted = $scorecard->evaluations()->whereNot('status', 'draft')->exists();

            if ($hasSubmitted) {
                $newScorecard = QaScorecard::query()->create([
                    'team_id' => $scorecard->team_id,
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    'version' => $scorecard->version + 1,
                    'pass_threshold' => $data['pass_threshold'],
                    'notify_supervisor_on_autofail' => (bool) ($data['notify_supervisor_on_autofail'] ?? false),
                    'is_active' => (bool) ($data['is_active'] ?? true),
                ]);

                $this->syncTopics($newScorecard, $data['topics']);
                $this->scoring->assertScorecardWeightsValid($newScorecard->fresh('topics.criteria'));
                $scorecard->update(['is_active' => false]);

                return $newScorecard;
            }

            $scorecard->update([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'pass_threshold' => $data['pass_threshold'],
                'notify_supervisor_on_autofail' => (bool) ($data['notify_supervisor_on_autofail'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            $scorecard->topics()->each(function (QaTopic $topic): void {
                $topic->criteria()->delete();
                $topic->delete();
            });

            $this->syncTopics($scorecard, $data['topics']);
            $this->scoring->assertScorecardWeightsValid(
                $scorecard->fresh('topics.criteria')
            );

            return $scorecard;
        });
    }

    public function clone(QaScorecard $scorecard): QaScorecard
    {
        $scorecard->loadMissing('topics.criteria');

        return DB::transaction(function () use ($scorecard): QaScorecard {
            $clone = $scorecard->replicate(['id']);
            $clone->name = $scorecard->name.' (copy)';
            $clone->version = $scorecard->version + 1;
            $clone->is_active = false;
            $clone->push();

            foreach ($scorecard->topics as $topic) {
                $newTopic = $topic->replicate(['id', 'scorecard_id']);
                $newTopic->scorecard_id = $clone->id;
                $newTopic->team_id = $clone->team_id;
                $newTopic->push();

                foreach ($topic->criteria as $criterion) {
                    $newCriterion = $criterion->replicate(['id', 'topic_id']);
                    $newCriterion->topic_id = $newTopic->id;
                    $newCriterion->team_id = $clone->team_id;
                    $newCriterion->push();
                }
            }

            return $clone;
        });
    }

    public function assertTeam(
        Team $team,
        QaScorecard $scorecard,
    ): void {
        abort_unless($scorecard->team_id === $team->id, 404);
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(QaScorecard $scorecard): array
    {
        return [
            'id' => $scorecard->id,
            'name' => $scorecard->name,
            'description' => $scorecard->description,
            'version' => $scorecard->version,
            'pass_threshold' => (float) $scorecard->pass_threshold,
            'notify_supervisor_on_autofail' => $scorecard->notify_supervisor_on_autofail,
            'is_active' => $scorecard->is_active,
            'topics_count' => $scorecard->topics_count ?? $scorecard->topics()->count(),
            'evaluations_count' => $scorecard->evaluations_count ?? $scorecard->evaluations()->count(),
            'updated_at' => $scorecard->updated_at?->toIso8601String(),
            'topics' => $scorecard->topics->map(fn ($topic) => [
                'id' => $topic->id,
                'name' => $topic->name,
                'description' => $topic->description,
                'weight_percent' => (float) $topic->weight_percent,
                'sort_order' => $topic->sort_order,
                'criteria' => $topic->criteria->map(fn ($criterion) => [
                    'id' => $criterion->id,
                    'label' => $criterion->label,
                    'help_text' => $criterion->help_text,
                    'type' => $criterion->type->value,
                    'options_json' => $criterion->options_json ?? [],
                    'max_points' => (float) $criterion->max_points,
                    'is_auto_fail' => $criterion->is_auto_fail,
                    'sort_order' => $criterion->sort_order,
                ])->values(),
            ])->values(),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $topics
     */
    private function syncTopics(
        QaScorecard $scorecard,
        array $topics,
    ): void {
        foreach (array_values($topics) as $topicIndex => $topicData) {
            $topic = QaTopic::query()->create([
                'team_id' => $scorecard->team_id,
                'scorecard_id' => $scorecard->id,
                'name' => $topicData['name'],
                'description' => $topicData['description'] ?? null,
                'weight_percent' => $topicData['weight_percent'],
                'sort_order' => $topicData['sort_order'] ?? $topicIndex,
            ]);

            foreach (array_values($topicData['criteria'] ?? []) as $criterionIndex => $criterionData) {
                $type = QaCriterionType::from($criterionData['type']);
                $options = $criterionData['options_json'] ?? null;
                if ($type !== QaCriterionType::MultipleChoice) {
                    $options = null;
                }

                QaCriterion::query()->create([
                    'team_id' => $scorecard->team_id,
                    'topic_id' => $topic->id,
                    'label' => $criterionData['label'],
                    'help_text' => $criterionData['help_text'] ?? null,
                    'type' => $type,
                    'options_json' => $options,
                    'max_points' => $criterionData['max_points'],
                    'is_auto_fail' => (bool) ($criterionData['is_auto_fail'] ?? false),
                    'sort_order' => $criterionData['sort_order'] ?? $criterionIndex,
                ]);
            }
        }
    }
}
