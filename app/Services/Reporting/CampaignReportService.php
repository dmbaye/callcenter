<?php

namespace App\Services\Reporting;

use App\Enums\AttemptResult;
use App\Enums\ContactStatus;
use App\Enums\DispositionOutcome;
use App\Models\Campaign;
use App\Models\CampaignAttempt;
use App\Models\CampaignContact;
use App\Models\CampaignDisposition;
use App\Models\Team;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class CampaignReportService
{
    /**
     * @param  array<string,mixed>  $filters
     * @return array{summary:array<string,mixed>,byCampaign:list<array<string,mixed>>,results:list<array<string,mixed>>}
     */
    public function overview(
        Team $team,
        array $filters,
    ): array {
        [$from, $to] = $this->range($filters);
        $campaignId = isset($filters['campaign']) && $filters['campaign'] !== 'all' ? (int) $filters['campaign'] : null;

        $campaigns = Campaign::query()
            ->where('team_id', $team->id)
            ->where('kind', Campaign::KIND_OUTBOUND)
            ->when($campaignId, fn ($q) => $q->where('id', $campaignId))
            ->orderBy('name')
            ->get(['id', 'name', 'status']);

        $campaignIds = $campaigns->pluck('id')->all();

        $attempts = CampaignAttempt::query()
            ->where('team_id', $team->id)
            ->when($campaignIds !== [], fn ($q) => $q->whereIn('campaign_id', $campaignIds), fn ($q) => $q->whereRaw('1=0'))
            ->whereBetween('created_at', [$from, $to])
            ->get(['id', 'campaign_id', 'campaign_contact_id', 'user_id', 'result', 'disposition_id', 'dispositioned_at', 'created_at']);

        $dispositionOutcomes = CampaignDisposition::query()
            ->whereIn('campaign_id', $campaignIds ?: [0])
            ->pluck('outcome', 'id');

        $byCampaign = $campaigns->map(function (Campaign $campaign) use ($attempts, $dispositionOutcomes) {
            $rows = $attempts->where('campaign_id', $campaign->id);

            return $this->campaignMetrics($campaign, $rows, $dispositionOutcomes);
        })->values()->all();

        $summary = $this->summary($byCampaign, $attempts);
        $results = $this->resultBreakdown($attempts);

        return [
            'summary' => $summary,
            'byCampaign' => $byCampaign,
            'results' => $results,
        ];
    }

    /**
     * @param  Collection<int,CampaignAttempt>  $attempts
     * @param  Collection<int,DispositionOutcome|string>  $dispositionOutcomes
     * @return array<string,mixed>
     */
    private function campaignMetrics(
        Campaign $campaign,
        Collection $attempts,
        $dispositionOutcomes,
    ): array {
        $totalAttempts = $attempts->count();
        $uniqueContacts = $attempts
            ->pluck('campaign_contact_id')
            ->filter()
            ->unique()
            ->count();
        $reached = $attempts
            ->where('result', AttemptResult::Connected)
            ->count();
        $uniqueReached = $attempts
            ->where('result', AttemptResult::Connected)->pluck('campaign_contact_id')
            ->filter()
            ->unique()
            ->count();
        $callbacks = $attempts->filter(function ($a) use ($dispositionOutcomes) {
            $outcome = $dispositionOutcomes[$a->disposition_id] ?? null;
            $value = $outcome instanceof DispositionOutcome ? $outcome->value : $outcome;

            return $value === DispositionOutcome::Callback->value;
        })->count();
        $conversions = $attempts->filter(function ($a) use ($dispositionOutcomes) {
            $outcome = $dispositionOutcomes[$a->disposition_id] ?? null;
            $value = $outcome instanceof DispositionOutcome ? $outcome->value : $outcome;

            return $value === DispositionOutcome::Success->value;
        })->count();

        $contactsTotal = CampaignContact::query()->where('campaign_id', $campaign->id)->count();
        $contactsDone = CampaignContact::query()
            ->where('campaign_id', $campaign->id)
            ->whereIn('status', [ContactStatus::Completed->value, ContactStatus::Exhausted->value, ContactStatus::Dnc->value])
            ->count();

        return [
            'id' => $campaign->id,
            'name' => $campaign->name,
            'status' => $campaign->status,
            'contacts_total' => $contactsTotal,
            'contacts_done' => $contactsDone,
            'attempts' => $totalAttempts,
            'unique_contacts_attempted' => $uniqueContacts,
            'reached' => $reached,
            'unique_reached' => $uniqueReached,
            'contact_rate' => $uniqueContacts > 0
                ? round(($uniqueReached / $uniqueContacts) * 100, 2)
                : null,
            'answer_rate' => $totalAttempts > 0
                ? round(($reached / $totalAttempts) * 100, 2)
                : null,
            'callbacks' => $callbacks,
            'conversions' => $conversions,
            'completion_rate' => $contactsTotal > 0
                ? round(($contactsDone / $contactsTotal) * 100, 2)
                : null,
        ];
    }

    /**
     * @param  list<array<string,mixed>>  $byCampaign
     * @param  Collection<int,CampaignAttempt>  $attempts
     * @return array<string,mixed>
     */
    private function summary(
        array $byCampaign,
        Collection $attempts,
    ): array {
        $totalAttempts = (int) array_sum(array_column($byCampaign, 'attempts'));
        $uniqueContacts = $attempts
            ->pluck('campaign_contact_id')
            ->filter()
            ->unique()
            ->count();
        $uniqueReached = $attempts
            ->where('result', AttemptResult::Connected)
            ->pluck('campaign_contact_id')
            ->filter()
            ->unique()
            ->count();

        return [
            'campaigns' => count($byCampaign),
            'attempts' => $totalAttempts,
            'unique_contacts' => $uniqueContacts,
            'reached' => (int) array_sum(array_column($byCampaign, 'reached')),
            'unique_reached' => $uniqueReached,
            'contact_rate' => $uniqueContacts > 0
                ? round(($uniqueReached / $uniqueContacts) * 100, 2)
                : null,
            'callbacks' => (int) array_sum(array_column($byCampaign, 'callbacks')),
            'conversions' => (int) array_sum(array_column($byCampaign, 'conversions')),
        ];
    }

    /**
     * @param  Collection<int,CampaignAttempt>  $attempts
     * @return list<array<string,mixed>>
     */
    private function resultBreakdown(Collection $attempts): array
    {
        return $attempts->groupBy(fn ($a) => $a->result?->value ?? 'unknown')
            ->map(fn (Collection $group, string $result) => [
                'result' => $result,
                'label' => AttemptResult::tryFrom($result)?->label() ?? $result,
                'count' => $group->count(),
            ])
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    /**
     * @param  array<string,mixed>  $filters
     * @return array{0:Carbon,1:Carbon}
     */
    private function range(array $filters): array
    {
        $to = ! empty($filters['to'])
            ? Carbon::parse((string) $filters['to'])->endOfDay()
            : now();
        $from = ! empty($filters['from'])
            ? Carbon::parse((string) $filters['from'])->startOfDay()
            : $to->copy()->subDays(6)->startOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [
                $to->copy()->startOfDay(),
                $from->copy()->endOfDay(),
            ];
        }

        return [$from, $to];
    }
}
