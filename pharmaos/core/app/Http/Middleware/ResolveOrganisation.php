<?php

namespace App\Http\Middleware;

use App\Models\Membership;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tenant routes: the client names the organisation in X-Org-Id; we set the RLS context and
 * confirm the user is an active member. The membership lookup itself runs under RLS.
 */
class ResolveOrganisation
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $orgId = (string) $request->header('X-Org-Id');
        if (! Str::isUuid($orgId)) {
            return response()->json(['message' => 'Send the organisation id in the X-Org-Id header.'], 400);
        }

        $user = $request->user();
        $this->context->set($orgId, $user->id);
        $membership = Membership::with('roles')->where('user_id', $user->id)->first();

        if (! $membership?->isActive()) {
            $this->context->clear();

            return response()->json(['message' => 'You are not an active member of this organisation.'], 403);
        }

        $this->context->setRoles($membership->roles->pluck('role')->all());

        return $next($request);
    }

    public function terminate(): void
    {
        $this->context->clear();
    }
}
