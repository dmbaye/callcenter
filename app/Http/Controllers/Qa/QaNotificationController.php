<?php

namespace App\Http\Controllers\Qa;

use App\Http\Controllers\Controller;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class QaNotificationController extends Controller
{
    public function read(Request $request, Team $currentTeam, string $id): RedirectResponse
    {
        $notification = $request->user()
            ->notifications()
            ->where('id', $id)
            ->whereRaw("(data::jsonb)->>'team_id' = ?", [(string) $currentTeam->id])
            ->whereRaw("(data::jsonb)->>'kind' = ?", ['qa_evaluation_failed'])
            ->firstOrFail();

        $notification->markAsRead();

        return back();
    }

    public function readAll(Request $request, Team $currentTeam): RedirectResponse
    {
        $request->user()
            ->unreadNotifications()
            ->whereRaw("(data::jsonb)->>'team_id' = ?", [(string) $currentTeam->id])
            ->whereRaw("(data::jsonb)->>'kind' = ?", ['qa_evaluation_failed'])
            ->get()
            ->markAsRead();

        return back();
    }
}
