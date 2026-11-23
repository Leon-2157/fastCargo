<?php

namespace App\Modules\Shared\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class TrackActiveSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();
        $last = (int) $session->get('active_session_last_seen', 0);
        if (now()->timestamp - $last >= 60) {
            DB::table('user_active_sessions')->upsert([[
                'id' => $session->getId(),
                'user_id' => $request->user()->getAuthIdentifier(),
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
                'last_active_at' => now(),
            ]], ['id'], ['user_id', 'ip_address', 'user_agent', 'last_active_at']);
            $session->put('active_session_last_seen', now()->timestamp);
        }

        return $next($request);
    }
}
