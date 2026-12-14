<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WrapUpOutcomesController extends Controller
{
    public function edit(Request $request): Response
    {
        $team = $request->user()->currentTeam;

        return Inertia::render('settings/WrapUpOutcomes', [
            'outcomes' => $team->wrapUpOutcomes(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $team = $request->user()->currentTeam;

        $data = $request->validate([
            'outcomes' => ['required', 'array', 'min:1', 'max:30'],
            'outcomes.*.label' => ['required', 'string', 'max:60'],
            'outcomes.*.value' => ['nullable', 'string', 'max:60'],
        ]);

        $seen = [];
        $outcomes = [];

        foreach ($data['outcomes'] as $item) {
            $label = trim((string) $item['label']);
            $value = Str::slug((string) ($item['value'] ?: $label), '_');

            if ($value === '' || isset($seen[$value])) {
                throw ValidationException::withMessages([
                    'outcomes' => __('Each outcome must have a unique name/value.'),
                ]);
            }

            $seen[$value] = true;
            $outcomes[] = ['value' => $value, 'label' => $label];
        }

        $team->forceFill(['wrap_up_outcomes' => $outcomes])->save();

        return back();
    }
}
