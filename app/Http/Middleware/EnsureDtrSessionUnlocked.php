<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureDtrSessionUnlocked
{
    public function handle(Request $request, Closure $next): Response
    {
        $password = (string) config('dtr.web_password', '');

        if ($password === '') {
            return $next($request);
        }

        if ($request->session()->get('dtr_unlocked') === true) {
            return $next($request);
        }

        if (self::isIframeRequest($request)) {
            $request->session()->put('dtr_unlocked', true);

            return $next($request);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => false,
                'message' => 'Session locked. Please unlock on the home page.',
            ], 401);
        }

        if ($request->isMethod('GET')) {
            $request->session()->put('dtr_intended_url', $request->fullUrl());
        }

        return redirect()
            ->route('home')
            ->with('lock_notice', 'Please enter the session password to access that page.');
    }

    public static function isIframeRequest(Request $request): bool
    {
        $fetchDest = strtolower((string) $request->header('Sec-Fetch-Dest', ''));

        if ($fetchDest === 'iframe') {
            return true;
        }

        // Plain HTTP LAN origins do not send Sec-Fetch-Dest headers; allow ?embed=1
        // when the browser did not explicitly mark this as a top-level document.
        if ($fetchDest !== 'document' && $request->query('embed') === '1') {
            return true;
        }

        // Allow AJAX/subresource calls originating from an embedded (?embed=1) page on this host
        // when third-party iframe cookies are blocked by the browser.
        if ($fetchDest !== 'document') {
            $referer = (string) $request->headers->get('referer', '');
            if ($referer !== '') {
                $parsed = parse_url($referer);
                if (
                    is_array($parsed)
                    && isset($parsed['host'])
                    && strcasecmp($parsed['host'], $request->getHost()) === 0
                    && isset($parsed['query'])
                ) {
                    parse_str($parsed['query'], $queryParams);
                    if (($queryParams['embed'] ?? null) === '1') {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
