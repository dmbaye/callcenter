<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateWrapUpOutcomesRequest;
use App\Services\WrapUpOutcomesService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WrapUpOutcomesController extends Controller
{
    public function __construct(private WrapUpOutcomesService $service) {}

    public function edit(Request $request): Response
    {
        return Inertia::render('settings/WrapUpOutcomes', [
            'outcomes' => $request->user()->currentTeam->wrapUpOutcomes(),
        ]);
    }

    public function update(UpdateWrapUpOutcomesRequest $request): RedirectResponse
    {
        $this->service->update($request->user()->currentTeam, $request->outcomes());

        return back();
    }
}
