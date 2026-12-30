<?php

namespace Botble\RushCare\Services;

use Botble\RushCare\Domain\PinPolicy;
use Botble\RushCare\Models\AuditLog;
use Botble\RushCare\Models\Staff;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Staff who sell on paired phones. The PIN is only ever stored as a salted PBKDF2 hash. */
class StaffService
{
    public const ROLES = ['attendant', 'pharmacist', 'owner'];

    /** @throws DomainException with a reason code: format|too_simple */
    public function create(string $name, string $role, string $pin, int $discountLimit, int $userId): Staff
    {
        $this->assertPin($pin);

        return DB::transaction(function () use ($name, $role, $pin, $discountLimit, $userId): Staff {
            $staff = new Staff(['name' => trim($name), 'role' => $role, 'discount_limit_ugx' => $discountLimit]);
            $this->storePin($staff, $pin); // saves: the row is never written without a PIN hash
            $this->audit($staff, 'staff.add', $userId, ['name' => $staff->name, 'role' => $role, 'discount_limit_ugx' => $discountLimit]);

            return $staff;
        });
    }

    /** @throws DomainException with a reason code */
    public function update(Staff $staff, string $role, int $discountLimit, bool $active, ?string $newPin, int $userId): void
    {
        if ($newPin !== null) {
            $this->assertPin($newPin);
        }
        DB::transaction(function () use ($staff, $role, $discountLimit, $active, $newPin, $userId): void {
            $staff->forceFill(['role' => $role, 'discount_limit_ugx' => $discountLimit, 'active' => $active])->save();
            if ($newPin !== null) {
                $this->storePin($staff, $newPin);
            }
            $this->audit($staff, 'staff.update', $userId, ['role' => $role, 'discount_limit_ugx' => $discountLimit, 'active' => $active, 'pin_changed' => $newPin !== null]);
        });
    }

    private function assertPin(string $pin): void
    {
        $weak = PinPolicy::weakReason($pin);
        if ($weak !== null) {
            throw new DomainException($weak);
        }
    }

    private function storePin(Staff $staff, string $pin): void
    {
        $salt = bin2hex(random_bytes(16));
        $staff->forceFill(['pin_salt' => $salt, 'pin_iterations' => PinPolicy::ITERATIONS, 'pin_hash' => PinPolicy::hash($pin, $salt, PinPolicy::ITERATIONS)])->save();
    }

    /** @param  array<string, mixed>  $after */
    private function audit(Staff $staff, string $action, int $userId, array $after): void
    {
        AuditLog::query()->create([
            'actor_type' => 'user', 'actor_id' => (string) $userId, 'action' => $action,
            'subject_type' => 'staff', 'subject_id' => $staff->id, 'occurred_at' => now('UTC'), 'after' => $after,
        ]);
    }
}
