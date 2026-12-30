<?php

namespace Botble\RushCare\Http\Middleware;

use Botble\RushCare\Models\Membership;
use Botble\RushCare\Support\ShopContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sets ShopContext from the signed-in user's membership; 403 if they have none. */
class EnsureShopMember
{
    public function __construct(private ShopContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $userId = $request->user()?->getAuthIdentifier();
        abort_if($userId === null, 401);

        $wanted = $request->session()->get('rush_care_shop_id');
        $membership = Membership::query()->where('user_id', $userId)
            ->when($wanted, fn ($q) => $q->orderByRaw('shop_id = ? desc', [$wanted]))
            ->orderBy('created_at')
            ->first();

        abort_if($membership === null, 403, trans('plugins/rush-care::counter.no_shop'));

        $this->context->set($membership->shop_id, $membership->role);

        return $next($request);
    }
}
