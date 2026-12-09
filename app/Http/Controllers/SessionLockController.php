<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureDtrSessionUnlocked;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SessionLockController extends Controller
{
    public function index(Request $request): View
    {
        $password = (string) config('dtr.web_password', '');
        $passwordRequired = $password !== '';
        $isIframe = EnsureDtrSessionUnlocked::isIframeRequest($request);

        if ($isIframe) {
            $request->session()->put('dtr_unlocked', true);
        }

        $isUnlocked = !$passwordRequired
            || $isIframe
            || $request->session()->get('dtr_unlocked') === true;

        return view('welcome', [
            'isUnlocked' => $isUnlocked,
            'passwordRequired' => $passwordRequired && !$isIframe,
        ]);
    }

    public function unlock(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'string'],
        ]);

        $expected = (string) config('dtr.web_password', '');
        $provided = (string) $request->input('password', '');

        if ($expected === '' || !hash_equals($expected, $provided)) {
            return redirect()
                ->route('home')
                ->withErrors(['password' => 'Incorrect session password. Please try again.']);
        }

        $intended = $request->session()->pull('dtr_intended_url');

        $request->session()->regenerate();
        $request->session()->put('dtr_unlocked', true);

        if (is_string($intended) && $this->isSafeInternalUrl($intended, $request)) {
            return redirect()->to($intended);
        }

        return redirect()->route('home');
    }

    public function lock(Request $request): RedirectResponse
    {
        $request->session()->forget(['dtr_unlocked', 'dtr_intended_url']);
        $request->session()->regenerateToken();

        return redirect()
            ->route('home')
            ->with('lock_status', 'Session locked.');
    }

    private function isSafeInternalUrl(string $url, Request $request): bool
    {
        $parsed = parse_url($url);

        if ($parsed === false) {
            return false;
        }

        if (!isset($parsed['host'])) {
            return str_starts_with($url, '/') && !str_starts_with($url, '//');
        }

        return strcasecmp($parsed['host'], $request->getHost()) === 0;
    }
}
