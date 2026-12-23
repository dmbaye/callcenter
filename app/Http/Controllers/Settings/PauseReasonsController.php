<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Settings\Asterisk\AuthorizesAsteriskSettings;
use App\Http\Requests\Settings\PauseReasonRequest;
use App\Http\Requests\Settings\ReorderPauseReasonsRequest;
use App\Models\PauseReason;
use App\Services\Telephony\PauseReasonService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PauseReasonsController extends Controller
{
    use AuthorizesAsteriskSettings;

    public function __construct(private PauseReasonService $service) {}

    public function index(Request $request): Response
    {
        $team = $this->authorizedTeam($request);

        return Inertia::render('settings/PauseReasons', [
            'reasons' => $this->service->list($team),
            'max' => (int) config('agents.max_pause_reasons', 30),
        ]);
    }

    public function store(PauseReasonRequest $request): RedirectResponse
    {
        $team = $this->authorizedTeam($request);
        $this->service->create($team, $request->name());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Motif ajouté.']);

        return back(303);
    }

    public function update(PauseReasonRequest $request, PauseReason $reason): RedirectResponse
    {
        $team = $this->authorizedTeam($request);
        abort_unless($reason->team_id === $team->id, 404);

        $reason->update(['name' => $request->name()]);

        return back(303);
    }

    public function reorder(ReorderPauseReasonsRequest $request): RedirectResponse
    {
        $team = $this->authorizedTeam($request);
        $this->service->reorder($team, $request->ids());

        return back(303);
    }

    public function destroy(Request $request, PauseReason $reason): RedirectResponse
    {
        $team = $this->authorizedTeam($request);
        abort_unless($reason->team_id === $team->id, 404);

        $reason->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Motif supprimé.']);

        return back(303);
    }
}
