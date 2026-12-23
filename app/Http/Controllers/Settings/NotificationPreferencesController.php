<?php

namespace App\Http\Controllers\Settings;

use App\Enums\TeamRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateNotificationPreferencesRequest;
use App\Support\NotificationPreferences;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationPreferencesController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $isAdminSomewhere = $user->teamMemberships()
            ->whereIn('role', [TeamRole::Owner->value, TeamRole::Admin->value])
            ->exists();

        return Inertia::render('settings/Notifications', [
            'categories' => collect(NotificationPreferences::categories())
                ->reject(fn (array $category) => $category['admin_only'] && ! $isAdminSomewhere)
                ->map(fn (array $category, string $key) => [
                    'key' => $key,
                    'label' => $category['label'],
                    'description' => $category['description'],
                ])
                ->values()
                ->all(),
            'preferences' => NotificationPreferences::resolve($user->notification_preferences),
        ]);
    }

    public function update(UpdateNotificationPreferencesRequest $request): RedirectResponse
    {
        $user = $request->user();
        $merged = NotificationPreferences::resolve($user->notification_preferences);

        foreach ($merged as $key => $channels) {
            foreach (array_keys($channels) as $channel) {
                $input = $request->preferences();
                if (isset($input[$key][$channel])) {
                    $merged[$key][$channel] = (bool) $input[$key][$channel];
                }
            }
        }

        $user->forceFill(['notification_preferences' => $merged])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Notification preferences saved.')]);

        return back();
    }
}
