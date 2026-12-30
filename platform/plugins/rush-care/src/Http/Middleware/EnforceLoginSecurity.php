<?php

namespace Botble\RushCare\Http\Middleware;

use Botble\RushCare\Services\LoginSecurityService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every web request of a signed-in user (ported from IRON's EnforceLoginSecurity):
 *  1. Idle sign-out after N minutes without real activity. Background sync calls don't count;
 *     page loads and form posts do. Paired counter phones use a device token, not a session, so
 *     this never stops a counter. An owner's unsent sales stay on the phone until they sign in.
 *  2. While an emailed sign-in code is pending, every page sends the person to the code screen.
 */
class EnforceLoginSecurity
{
    private const OPEN_ROUTES = [
        'rush-care.login-code.show', 'rush-care.login-code.verify', 'rush-care.login-code.resend',
        'access.logout', 'access.login', 'access.login.post',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();
        if (! $user || ! $request->hasSession()) {
            return $next($request);
        }

        $session = $request->session();
        $route = (string) $request->route()?->getName();
        $open = in_array($route, self::OPEN_ROUTES, true);

        $idle = LoginSecurityService::settings()['idle_minutes'];
        $last = (int) $session->get(LoginSecurityService::SESSION_ACTIVITY, 0);
        if ($idle > 0 && $last > 0 && (time() - $last) > $idle * 60 && ! $open) {
            Auth::guard('web')->logout();
            $session->invalidate();
            $session->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => trans('plugins/rush-care::auth.idle'), 'signed_out' => true], 401)
                : redirect()->route('access.login');
        }
        if (! $request->expectsJson() || $last === 0) {
            $session->put(LoginSecurityService::SESSION_ACTIVITY, time());
        }

        if (LoginSecurityService::settings()['email_code']
            && (int) $session->get(LoginSecurityService::SESSION_PENDING) === (int) $user->getAuthIdentifier() && ! $open) {
            if ($request->expectsJson()) {
                return response()->json(['message' => trans('plugins/rush-care::auth.code.enter_first')], 403);
            }
            if ($request->isMethod('GET')) {
                $session->put('url.intended', $request->fullUrl());
            }

            return redirect()->route('rush-care.login-code.show');
        }

        return $next($request);
    }
}
