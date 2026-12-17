<?php

namespace App\Http\Controllers;

use App\Http\Requests\TokenRequest;
use App\Models\ApiToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TokenController extends Controller
{
    public function index()
    {
        return response()->view('admin.tokens', ['tokens' => ApiToken::latest('id')->paginate(20)])
            ->header('Cache-Control', 'no-store');
    }

    public function store(TokenRequest $request)
    {
        $secret = bin2hex(random_bytes(32));
        $request->attributes->set('audit_action', 'issue_token');
        DB::transaction(fn () => ApiToken::create($request->validated() + [
            'user_id' => $request->user()->id,
            'token_hash' => hash('sha256', $secret),
        ]));

        return to_route('tokens.index')->with(['notice' => 'Токен создан.', 'issued_token' => $secret]);
    }

    public function revoke(Request $request, ApiToken $token)
    {
        $request->attributes->set('audit_action', 'revoke_token');
        DB::transaction(function () use ($token) {
            $token = ApiToken::lockForUpdate()->findOrFail($token->id);
            if ($token->revoked_at === null) {
                $token->update(['revoked_at' => now()]);
            }
        }, 3);

        return back()->with('notice', 'Токен отозван.');
    }
}
