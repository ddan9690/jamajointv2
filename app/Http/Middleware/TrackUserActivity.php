<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrackUserActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            $lastActive = $user->last_active_at;

            if (! $lastActive || $lastActive->lt(now()->subSeconds(20))) {
                $user->forceFill([
                    'last_active_at' => now(),
                    'last_login_ip' => $request->ip(),
                ])->saveQuietly();
            }
        }

        return $next($request);
    }
}
