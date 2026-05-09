<?php

namespace App\Http\Middleware;

use App\Models\PersonalAccessToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateOptionalApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plainToken = $request->bearerToken();

        if (! $plainToken) {
            return $next($request);
        }

        $accessToken = PersonalAccessToken::where('token', hash('sha256', $plainToken))->first();

        if (! $accessToken || ($accessToken->expires_at && $accessToken->expires_at->isPast())) {
            return $next($request);
        }

        $accessToken->forceFill(['last_used_at' => now()])->save();
        Auth::login($accessToken->tokenable);
        $request->setUserResolver(fn () => $accessToken->tokenable);

        return $next($request);
    }
}
