<?php

namespace App\Http\Controllers\Campaigns;

use App\Enums\ContactStatus;
use App\Enums\TeamRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Campaigns\BulkCampaignContactPriorityRequest;
use App\Http\Requests\Campaigns\BulkDestroyCampaignContactsRequest;
use App\Http\Requests\Campaigns\ImportCampaignContactsRequest;
use App\Http\Requests\Campaigns\StoreCampaignContactRequest;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Team;
use App\Services\Campaigns\CampaignContactsImporter;
use App\Services\Campaigns\CampaignContactsService;
use App\Services\PlanLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CampaignContactsController extends Controller
{
    use AuthorizesCampaigns;

    public function __construct(
        private CampaignContactsService $service,
    ) {}

    public function import(
        ImportCampaignContactsRequest $request,
        Team $currentTeam,
        Campaign $campaign,
        CampaignContactsImporter $importer,
        PlanLimits $limits,
    ): RedirectResponse {
        $this->authorizeManage($request, $currentTeam, $campaign);
        $limits->ensureFeature($currentTeam, 'campaigns', 'file');

        $stats = $importer
            ->import($campaign, $request->file('file')
                ->getRealPath());

        Inertia::flash('toast', [
            'type' => $stats['imported'] > 0 ? 'success' : 'warning',
            'message' => __(':imported imported, :duplicates duplicates, :invalid invalid numbers, :dnc on the Do-Not-Call list.', $stats),
        ]);

        return back();
    }

    public function store(
        StoreCampaignContactRequest $request,
        Team $currentTeam,
        Campaign $campaign,
    ): RedirectResponse {
        $this->authorizeManage($request, $currentTeam, $campaign);
        $this->service->create($currentTeam, $campaign, $request->validated());

        return back();
    }

    public function update(
        StoreCampaignContactRequest $request,
        Team $currentTeam,
        Campaign $campaign,
        CampaignContact $contact,
    ): RedirectResponse {
        $this->authorizeManage($request, $currentTeam, $campaign);
        abort_unless($contact->campaign_id === $campaign->id, 404);
        $this->service->update($currentTeam, $campaign, $contact, $request->validated());

        return back();
    }

    public function bulkPriority(
        BulkCampaignContactPriorityRequest $request,
        Team $currentTeam,
        Campaign $campaign,
    ): RedirectResponse {
        $this->authorizeManage($request, $currentTeam, $campaign);
        $updated = $this->service->bulkPriority($campaign, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Priority updated for :count contact(s).', ['count' => $updated]),
        ]);

        return back();
    }

    public function destroy(
        Request $request,
        Team $currentTeam,
        Campaign $campaign,
        CampaignContact $contact,
    ): RedirectResponse {
        $this->authorizeManage($request, $currentTeam, $campaign);
        abort_unless($contact->campaign_id === $campaign->id, 404);
        abort_if(in_array($contact->status, [
            ContactStatus::Dialing,
            ContactStatus::Wrapup,
        ], true), 422, __('This contact is in a call.'));
        $contact->delete();

        return back();
    }

    public function bulkDestroy(
        BulkDestroyCampaignContactsRequest $request,
        Team $currentTeam,
        Campaign $campaign,
    ): RedirectResponse {
        $this->authorizeManage($request, $currentTeam, $campaign);
        $deleted = $campaign->contacts()
            ->whereIn('id', $request->validated('ids'))
            ->whereNotIn('status', [ContactStatus::Dialing, ContactStatus::Wrapup])
            ->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __(':count contact(s) supprimé(s).', ['count' => $deleted]),
        ]);

        return back();
    }

    private function authorizeManage(
        Request $request,
        Team $team,
        Campaign $campaign,
    ): void {
        $this->ensureTeamCampaign($team, $campaign);
        abort_unless($request->user()->teamRole($team)?->isAtLeast(TeamRole::Admin), 403);
    }
}
