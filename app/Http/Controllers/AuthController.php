<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\AuditEntry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    public function form()
    {
        return view('admin.login');
    }

    public function login(LoginRequest $request)
    {
        $login = mb_strtolower($request->validated('login'));
        $key = 'admin-login:'.hash('sha256', $login.'|'.$request->ip());

        return Cache::lock($key.':lock', 10)->block(5, function () use ($request, $login, $key) {
            if (RateLimiter::tooManyAttempts($key, 5)) {
                return $this->rejected($login, RateLimiter::availableIn($key));
            }

            if (! Auth::attempt(['login' => $login, 'password' => $request->validated('password')])) {
                $attempts = RateLimiter::hit($key, 60);
                if ($attempts === 5) {
                    RateLimiter::clear($key);
                    RateLimiter::hit($key, 60);
                    RateLimiter::increment($key, 60, 4);
                }

                return $this->rejected($login, $attempts === 5 ? 60 : 0);
            }

            RateLimiter::clear($key);
            $request->session()->regenerate();
            $this->logSession($request, 'login');

            return redirect()->intended(route('polls.index'));
        });
    }

    public function logout(Request $request)
    {
        $this->logSession($request, 'logout');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function rejected(string $login, int $seconds)
    {
        $message = $seconds
            ? "Вход заблокирован. Повторите попытку через {$seconds} с."
            : 'Неверный логин или пароль.';

        return to_route('login')->withErrors(['login' => $message])->withInput(['login' => $login]);
    }

    private function logSession(Request $request, string $action): void
    {
        AuditEntry::create([
            'user_id' => Auth::id(),
            'occurred_at' => now(),
            'ip' => $request->ip(),
            'action' => $action,
            'entity' => 'users',
            'entity_id' => Auth::id(),
            'old_values' => [],
            'new_values' => [],
        ]);
    }
}
