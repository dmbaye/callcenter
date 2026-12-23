<?php

namespace App\Http\Controllers\Campaigns;

use App\Enums\TeamRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Campaigns\StoreDncNumbersRequest;
use App\Models\DncNumber;
use App\Models\Team;
use App\Services\Campaigns\DncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DncController extends Controller
{
    use AuthorizesCampaigns;

    public function __construct(private DncService $service) {}

    public function index(Request $request, Team $currentTeam): Response
    {
        abort_unless($this->canOperate($request->user(), $currentTeam), 403);

        $search = $request->string('search')->toString();

        return Inertia::render('campaigns/Dnc', [
            'numbers' => $this->service->paginate($currentTeam, $search, $request->integer('per_page', 10)),
            'search' => $search,
            'canManage' => (bool) $request->user()->teamRole($currentTeam)?->isAtLeast(TeamRole::Admin),
        ]);
    }

    public function store(
        StoreDncNumbersRequest $request,
        Team $currentTeam,
    ): RedirectResponse {
        abort_unless(
            $request->user()->teamRole($currentTeam)?->isAtLeast(TeamRole::Admin),
            403,
        );

        $count = $this->service
            ->store($currentTeam, $request->user(), $request->validated('numbers'), $request->validated('reason'));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => trans_choice(':count number added to the Do-Not-Call list.|:count numbers added to the Do-Not-Call list.', $count, ['count' => $count]),
        ]);

        return back();
    }

    public function destroy(
        Request $request,
        Team $currentTeam,
        DncNumber $number,
    ): RedirectResponse {
        abort_unless($request->user()->teamRole($currentTeam)?->isAtLeast(TeamRole::Admin), 403);
        abort_unless($number->team_id === $currentTeam->id, 404);

        $number->delete();

        return back();
    }
}
