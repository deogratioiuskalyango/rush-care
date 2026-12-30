<?php

namespace Botble\RushCare\Http\Middleware;

use Botble\ACL\Models\User;
use Botble\Base\Facades\BaseHelper;
use Botble\RushCare\Models\Membership;
use Closure;
use Illuminate\Http\Request;

/**
 * Owners and pharmacists work in Rush Care's own screens, never in the CMS admin
 * (IRON's RedirectToRoleConsole pattern). Super admins and staff without a shop
 * membership are not affected.
 */
class TenantConsoleOnly
{
    /** Admin routes a shop member may still use: signing out and their own profile. */
    private const ALLOWED = ['access.logout', 'users.profile.view', 'users.update-profile', 'users.change-password', 'users.update-preferences'];

    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();

        if (! $user instanceof User
            || $user->isSuperUser()
            || ! $request->is(BaseHelper::getAdminPrefix(), BaseHelper::getAdminPrefix().'/*')
            || $request->routeIs(...self::ALLOWED)
            || ! Membership::query()->where('user_id', $user->id)->exists()) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['message' => trans('plugins/rush-care::owner.cms_off_limits')], 403);
        }

        return redirect()->route('rush-care.counter.owner');
    }
}
