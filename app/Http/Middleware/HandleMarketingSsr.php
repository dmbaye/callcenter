<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class HandleMarketingSsr
{
    /**
     * Enable Inertia SSR for marketing pages only.
     */
    public function handle(Request $request, Closure $next): Response
    {
        config([
            'inertia.ssr.enabled' => $request->routeIs(
                'home',
                'features',
                'pricing',
                'contact',
                'contact.store',
                'about',
                'solutions',
                'solutions.*',
                'legal.*',
            ),
        ]);

        return $next($request);
    }
}
