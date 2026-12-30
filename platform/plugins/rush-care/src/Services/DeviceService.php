<?php

namespace Botble\RushCare\Services;

use Botble\RushCare\Models\AuditLog;
use Botble\RushCare\Models\Device;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Pairing a counter phone: the owner makes a 6-digit code that works once, for 10 minutes;
 * the phone swaps it for a Sanctum token. Revoking deletes the token.
 */
class DeviceService
{
    public const CODE_MINUTES = 10;

    public const ABILITIES = ['sync:pull', 'sync:push'];

    /** @return array{0: Device, 1: string} the device and its one-time code */
    public function startPairing(string $label, int $userId): array
    {
        return DB::transaction(function () use ($label, $userId): array {
            do {
                $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
                $hash = hash('sha256', $code);
            } while (DB::table('rc_devices')->where('pair_code_hash', $hash)->exists());

            $device = Device::query()->create(['label' => trim($label), 'registered_by' => $userId]);
            $device->forceFill(['pair_code_hash' => $hash, 'pair_expires_at' => now()->addMinutes(self::CODE_MINUTES)])->save();
            $this->audit($device, 'device.pair_code', $userId);

            return [$device, $code];
        });
    }

    /**
     * Swap a code for a token. The lookup skips the shop scope on purpose: there is no shop yet,
     * and the one-time code is what proves which shop this is (like a Membership lookup at sign-in).
     *
     * @return array{token: string, device: Device}
     *
     * @throws DomainException when the code is wrong, used or expired
     */
    public function pair(string $code): array
    {
        return DB::transaction(function () use ($code): array {
            $device = Device::query()->withoutGlobalScope('shop')->where('pair_code_hash', hash('sha256', $code))
                ->whereNull('revoked_at')->where('pair_expires_at', '>', now())->lockForUpdate()->first();
            if ($device === null) {
                throw new DomainException('bad_code');
            }

            $device->tokens()->delete();
            $device->forceFill(['pair_code_hash' => null, 'pair_expires_at' => null, 'paired_at' => now(), 'last_seen_at' => now()])->save();

            return ['token' => $device->createToken('counter', self::ABILITIES)->plainTextToken, 'device' => $device];
        });
    }

    public function revoke(Device $device, int $userId): void
    {
        DB::transaction(function () use ($device, $userId): void {
            $device->tokens()->delete();
            $device->forceFill(['revoked_at' => now(), 'pair_code_hash' => null, 'pair_expires_at' => null])->save();
            $this->audit($device, 'device.revoke', $userId);
        });
    }

    private function audit(Device $device, string $action, int $userId): void
    {
        AuditLog::query()->create([
            'shop_id' => $device->shop_id, 'actor_type' => 'user', 'actor_id' => (string) $userId, 'action' => $action,
            'subject_type' => 'device', 'subject_id' => $device->id, 'occurred_at' => now('UTC'), 'after' => ['label' => $device->label],
        ]);
    }
}
