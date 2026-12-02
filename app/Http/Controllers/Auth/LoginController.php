<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class LoginController extends Controller
{
    /**
     * Maximum failed logins per address and IP address per minute.
     *
     * @var int
     */
    private const MAX_ATTEMPTS = 5;

    /**
     * Display the login page.
     */
    public function show(): Response
    {
        return Inertia::render('Auth/Login');
    }

    /**
     * Log in with e-mail address and password. The page after it is a full page load instead of an
     * Inertia visit: the session cookie changes with the login, and the redirect followed inside the
     * request of the form could leave the browser on the login page until a reload.
     */
    public function store(Request $request): SymfonyResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);
        $credentials['email'] = mb_strtolower(trim($credentials['email']));

        $throttleKey = 'login:'.Str::transliterate($credentials['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => 'Zu viele Versuche. Bitte warte '.RateLimiter::availableIn($throttleKey).' Sekunden.',
            ]);
        }

        if (! Auth::attempt([...$credentials, 'is_disabled' => false], $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages(['email' => 'E-Mail-Adresse oder Passwort ist falsch.']);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        $request->user()->forceFill(['last_login_at' => now()])->saveQuietly();

        return Inertia::location($this->targetAfterLogin($request));
    }

    /**
     * Page after the login: the one that sent the guest to the login, else the dashboard. Only path
     * and query are kept, so the browser stays on the address it used (a host or scheme generated
     * behind the reverse proxy can differ from it).
     */
    private function targetAfterLogin(Request $request): string
    {
        $intended = parse_url((string) $request->session()->pull('url.intended', '')) ?: [];
        $path = $intended['path'] ?? '';

        if ($path === '' || ! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return route('dashboard', absolute: false);
        }

        return $path.(isset($intended['query']) ? '?'.$intended['query'] : '');
    }

    /**
     * Log out.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
