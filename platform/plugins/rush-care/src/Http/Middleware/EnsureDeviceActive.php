<?php

namespace Botble\RushCare\Http\Middleware;

use Botble\RushCare\Models\Device;
use Botble\RushCare\Support\ShopContext;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Counter API: the bearer token must belong to a paired, not revoked device with the ability
 * for this route. Sets ShopContext to the device's shop with the attendant role (the least).
 */
class EnsureDeviceActive
{
    public function __construct(private ShopContext $context) {}

    public function handle(Request $request, Closure $next, string $ability): Response
    {
        /** @var mixed $device the Sanctum guard returns whichever model owns the token */
        $device = $request->user();
        $token = $device instanceof Device ? $device->currentAccessToken() : null;
        if (! $device instanceof Device || $device->revoked_at !== null || ! $token instanceof PersonalAccessToken || ! $token->can($ability)) {
            return response()->json(['message' => 'device_revoked'], 401);
        }

        $this->context->set($device->shop_id, 'attendant');
        $request->attributes->set('rc_device', $device);
        if ($device->last_seen_at === null || $device->last_seen_at->lt(now()->subMinutes(5))) {
            $device->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
