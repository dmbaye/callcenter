<?php

namespace App\Services\Campaigns;

use App\Enums\ContactStatus;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Team;
use App\Services\Telephony\PhoneNumbers;
use Illuminate\Validation\ValidationException;

class CampaignContactsService
{
    public function create(
        Team $team,
        Campaign $campaign,
        array $data,
    ): CampaignContact {
        $phone = $this->normalizedPhone($team, $campaign, $data['phone']);

        return $campaign
            ->contacts()
            ->create([
                ...$data,
                'phone' => $phone,
                'status' => ContactStatus::Pending,
            ]);
    }

    public function update(
        Team $team,
        Campaign $campaign,
        CampaignContact $contact,
        array $data,
    ): void {
        abort_if(in_array($contact->status, [ContactStatus::Dialing, ContactStatus::Wrapup], true), 422, __('This contact is in a call.'));

        $phone = $this->normalizedPhone($team, $campaign, $data['phone'], $contact->id);
        $contact->update([...$data, 'phone' => $phone]);
    }

    public function bulkPriority(Campaign $campaign, array $data): int
    {
        $conditions = array_filter([
            'country' => $data['country'] ?? null,
            'region' => $data['region'] ?? null,
            'cercle' => $data['cercle'] ?? null,
            'commune' => $data['commune'] ?? null,
        ], fn ($value) => filled($value));

        if ($conditions === []) {
            throw ValidationException::withMessages([
                'region' => __('Choose at least one condition (country, region, cercle or commune).'),
            ]);
        }

        return $campaign
            ->contacts()
            ->where($conditions)
            ->update(['priority' => (int) $data['priority']]);
    }

    private function normalizedPhone(
        Team $team,
        Campaign $campaign,
        string $rawPhone,
        ?int $ignoreId = null,
    ): string {
        $phone = PhoneNumbers::normalize($rawPhone);

        if ($phone === null) {
            throw ValidationException::withMessages([
                'phone' => __('This phone number is not valid.'),
            ]);
        }

        if ($team->dncNumbers()->where('phone', $phone)->exists()) {
            throw ValidationException::withMessages([
                'phone' => __('This number is on the Do-Not-Call list.'),
            ]);
        }

        $exists = $campaign->contacts()->where('phone', $phone);
        if ($ignoreId !== null) {
            $exists->whereKeyNot($ignoreId);
        }

        if ($exists->exists()) {
            throw ValidationException::withMessages([
                'phone' => __('This number is already in the campaign.'),
            ]);
        }

        return $phone;
    }
}
