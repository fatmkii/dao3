<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class WebSession
{
    public static function migrationOpen(): bool
    {
        return now()->timestamp < strtotime('2027-02-01T00:00:00+08:00');
    }

    public static function loginNewAccount(Request $request, User $user): void
    {
        $request->attributes->set('new_binggan', $user->binggan);
        try {
            self::login($request, $user);
        } catch (\Throwable $failure) {
            // The registration is committed even if retiring the guest ID fails.
            $request->attributes->set('session_write_failed', true);
            report($failure);
        }
    }

    public static function login(Request $request, User $user, bool $rotate = false): void
    {
        $session = $request->session();
        $started = $rotate ? $session->get('started') : now()->timestamp;
        $partition = $rotate ? $session->get('partition') : Str::random(32);
        $session->flush();
        Auth::guard('web')->login($user);
        $session->regenerateToken();
        $session->put(['started' => $started, 'partition' => $partition, 'version' => (int) $user->web_session_version]);
        $request->attributes->set('web_session_created', true);
    }

    public static function valid(Request $request, User $user): bool
    {
        $session = $request->session();

        return $user->loginAllowed() && $session->get('version') === (int) $user->web_session_version
            && is_int($session->get('started')) && filled($session->get('partition'))
            && ($user->password || $session->get('started') > now()->subDays(180)->timestamp);
    }

    public static function logout(Request $request): void
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->attributes->set('discard_session', true);
    }
}
