<?php

namespace App\Http\Middleware;

use App\Support\CurrentAgency;
use Closure;
use Illuminate\Http\Request;

class SetCurrentAgency
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user && ! $user->is_active) {
            $user->currentAccessToken()?->delete();

            return response()->json(['message' => 'Tu usuario está desactivado.'], 401);
        }
        CurrentAgency::set($user?->agency_id);

        try {
            return $next($request);
        } finally {
            CurrentAgency::clear();
        }
    }
}
