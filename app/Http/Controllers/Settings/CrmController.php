<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CrmController extends Controller
{
    public function edit(Request $request): Response
    {
        $team = $request->user()?->currentTeam;

        $objects = $team
            ? $team->crmObjects()->withCount('records')->orderBy('name')->get(['id', 'name', 'slug', 'icon', 'is_active'])->map(fn ($o) => [
                'id' => $o->id,
                'name' => $o->name,
                'slug' => $o->slug,
                'icon' => $o->icon,
                'is_active' => $o->is_active,
                'records_count' => $o->records_count,
            ])->values()
            : collect();

        $activeObjects = $objects->where('is_active', true)->values();

        return Inertia::render('settings/Crm', [
            'crmEnabled' => (bool) ($team?->crm_enabled ?? true),
            'canManageTeam' => $team ? in_array($request->user()->teamRole($team)?->value, ['owner', 'admin'], true) : false,
            'objects' => $objects,
            'activeObjects' => $activeObjects,
        ]);
    }
}
