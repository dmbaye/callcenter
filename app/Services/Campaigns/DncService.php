<?php

namespace App\Services\Campaigns;

use App\Enums\ContactStatus;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\DncNumber;
use App\Models\Team;
use App\Models\User;
use App\Services\Telephony\PhoneNumbers;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class DncService
{
    public function paginate(
        Team $team,
        ?string $search,
        int $perPage,
    ): LengthAwarePaginator {
        $perPage = in_array($perPage, [10, 15, 25, 50, 100], true) ? $perPage : 10;
        $search = $search ?? '';

        return $team->dncNumbers()
            ->with('addedBy:id,name')
            ->when($search !== '', fn ($query) => $query->where('phone', 'like', '%'.preg_replace('/\D/', '', $search).'%'))
            ->latest()
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (DncNumber $number) => [
                'id' => $number->id,
                'phone' => $number->phone,
                'reason' => $number->reason,
                'addedBy' => $number->addedBy?->name,
                'createdAt' => $number->created_at?->toIso8601String(),
            ]);
    }

    public function store(
        Team $team,
        User $user,
        string $numbers,
        ?string $reason,
    ): int {
        $phones = collect(preg_split('/[\r\n,;]+/', $numbers) ?: [])
            ->map(fn ($raw) => PhoneNumbers::normalize($raw))
            ->filter()
            ->unique()
            ->values();

        $now = now();

        foreach ($phones->chunk(500) as $chunk) {
            $team->dncNumbers()->getQuery()->insertOrIgnore($chunk->map(fn ($phone) => [
                'team_id' => $team->id,
                'phone' => $phone,
                'reason' => $reason,
                'added_by' => $user->id,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());

            CampaignContact::query()
                ->whereIn('campaign_id', Campaign::query()->where('team_id', $team->id)->select('id'))
                ->whereIn('phone', $chunk->all())
                ->whereIn('status', [ContactStatus::Pending->value, ContactStatus::Callback->value, ContactStatus::Reserved->value])
                ->update(['status' => ContactStatus::Dnc, 'next_attempt_at' => null, 'updated_at' => $now]);
        }

        return $phones->count();
    }
}
