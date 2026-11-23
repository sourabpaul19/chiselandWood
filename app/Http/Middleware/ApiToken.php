<?php

namespace App\Http\Middleware;

use App\Models\ApiToken as Token;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer-token auth for /api (blueprint: API / integration layer). Usage: ->middleware('api.token:projects.read').
 * The token acts as its user (company scoping and permissions follow that user); each route needs the named ability.
 */
class ApiToken
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $plain = $request->bearerToken() ?? $request->header('X-Api-Token');
        $token = $plain ? Token::with('user')->where('token_hash', hash('sha256', $plain))->first() : null;
        if (!$token || !$token->isLive() || $token->user?->status !== 'active') {
            return response()->json(['error' => 'unauthorised', 'message' => 'Missing, revoked or expired API token.'], 401);
        }
        if (!$token->can($ability)) {
            return response()->json(['error' => 'forbidden', 'message' => "This token is not allowed to use '$ability'."], 403);
        }
        $token->forceFill(['last_used_at' => now(), 'last_ip' => $request->ip()])->saveQuietly();
        auth()->setUser($token->user);
        $request->attributes->set('api_token', $token);

        return $next($request);
    }
}
