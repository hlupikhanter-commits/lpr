<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;

class AuthenticatePollToken
{
    public function handle(Request $request, Closure $next)
    {
        $secret = $request->bearerToken();
        $token = is_string($secret) && strlen($secret) === 64
            ? ApiToken::whereNull('revoked_at')->where('token_hash', hash('sha256', $secret))->first()
            : null;

        if (! $token) {
            return response()->json(['message' => 'Требуется действующий Bearer-токен.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        $request->attributes->set('token_id', $token->id);

        return $next($request);
    }
}
