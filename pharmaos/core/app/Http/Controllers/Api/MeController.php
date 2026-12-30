<?php

namespace App\Http\Controllers\Api;

use App\Domain\Access\PermissionMatrix;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    /** The signed-in user and every organisation they belong to (so the client can pick one). */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        // Cross-org read, limited to this user's own memberships.
        $memberships = TenantContext::system(fn (string $c) => Membership::on($c)
            ->with(['roles' => fn ($q) => $q->select('membership_id', 'role', 'facility_id'), 'organisation:id,name,type,country,is_demo'])
            ->where('user_id', $user->id)->where('status', 'active')->get());

        return response()->json([
            'user' => $user,
            'organisations' => $memberships->filter->isActive()->map(fn ($m) => [
                'organisation' => $m->organisation,
                'roles' => $m->roles->pluck('role')->unique()->values(),
                // For the web app to hide screens; the API still checks every request.
                'permissions' => PermissionMatrix::permissionsFor($m->roles->pluck('role')->unique()->values()->all()),
            ])->values(),
        ]);
    }
}
