<?php

namespace App\Http\Controllers\Api;

use App\Domain\Access\PermissionMatrix;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MemberController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('members.read');

        return response()->json(['data' => Membership::with(['user:id,name,email', 'roles:id,membership_id,role,facility_id'])->get()]);
    }

    /** Add an existing user to this organisation with roles. Accounts are created by onboarding, not here. */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('members.manage');
        $data = $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in(array_keys(PermissionMatrix::ROLES))],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);
        if (in_array('auditor', $data['roles'], true) && empty($data['expires_at'])) {
            $data['expires_at'] = now()->addDays(14); // auditors are time-boxed (05 §3 rule 6)
        }

        $user = User::where('email', $data['email'])->firstOrFail();
        $membership = DB::transaction(function () use ($user, $data) {
            $m = Membership::firstOrCreate(['user_id' => $user->id], ['status' => 'active', 'expires_at' => $data['expires_at'] ?? null]);
            foreach (array_unique($data['roles']) as $role) {
                $m->roles()->firstOrCreate(['role' => $role, 'facility_id' => null]);
            }

            return $m->load('roles');
        });

        return response()->json(['data' => $membership], 201);
    }
}
