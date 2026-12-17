<?php

namespace App\Http\Middleware;

use App\Models\ScannerApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateScannerApi
{
    public function handle(Request $request, Closure $next): Response
    {
        $plainTextToken = $request->bearerToken();

        if (! $plainTextToken) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $token = ScannerApiToken::query()
            ->where('token_hash', hash('sha256', $plainTextToken))
            ->first();

        if (! $token || $token->expires_at->isPast()) {
            $token?->delete();

            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $token->forceFill(['last_used_at' => now()])->save();
        $request->attributes->set('scanner_api_token', $token);
        $request->setUserResolver(fn () => $token->user);

        return $next($request);
    }
}
