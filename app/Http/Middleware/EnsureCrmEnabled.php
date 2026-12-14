<?php

namespace App\Http\Middleware;

use App\Models\Team;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCrmEnabled
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $team = $request->route('current_team');

        if ($team instanceof Team && ! ($team->crm_enabled ?? true)) {
            $user = $request->user();
            $role = $user?->teamRole($team)?->value;

            // Allow owners/admins to access config so they can re-enable the module.
            if (in_array($role, ['owner', 'admin'], true)) {
                return $next($request);
            }

            abort(404);
        }

        return $next($request);
    }
}
