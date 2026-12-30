<?php

namespace Botble\RushCare\Services;

use Botble\RushCare\Models\AuditLog;
use Botble\RushCare\Models\Prescription;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/**
 * Prescriptions are special personal data (DPPA 2019). Names are encrypted in the table; photos are
 * encrypted on the private disk; every read is written to the audit log.
 */
class PrescriptionService
{
    private const DISK = 'local';

    /** Viewing counts as access: log it. */
    public function viewed(Prescription $rx, ?int $userId, string $what = 'details'): void
    {
        AuditLog::query()->create([
            'actor_type' => 'user', 'actor_id' => (string) $userId, 'action' => 'prescription.view',
            'subject_type' => 'prescription', 'subject_id' => $rx->id, 'after' => ['what' => $what], 'occurred_at' => now(),
        ]);
    }

    public function attachPhoto(Prescription $rx, UploadedFile $file, ?int $userId): void
    {
        $ext = $file->guessExtension() === 'png' ? 'png' : 'jpg';
        // A new file each time: an earlier photo is part of the record and is never deleted.
        $path = "rush-care/prescriptions/{$rx->getAttribute('shop_id')}/{$rx->id}-".now()->format('YmdHis').'-'.bin2hex(random_bytes(3)).".{$ext}.enc";
        Storage::disk(self::DISK)->put($path, Crypt::encryptString((string) file_get_contents($file->getRealPath())));
        $rx->forceFill(['photo_path' => $path])->save();
        AuditLog::query()->create([
            'actor_type' => 'user', 'actor_id' => (string) $userId, 'action' => 'prescription.photo',
            'subject_type' => 'prescription', 'subject_id' => $rx->id, 'after' => ['path' => basename($path)], 'occurred_at' => now(),
        ]);
    }

    /** @return array{0: string, 1: string}|null decrypted bytes and mime type */
    public function photo(Prescription $rx): ?array
    {
        if (! $rx->photo_path || ! Storage::disk(self::DISK)->exists($rx->photo_path)) {
            return null;
        }

        return [Crypt::decryptString((string) Storage::disk(self::DISK)->get($rx->photo_path)), str_contains($rx->photo_path, '.png.') ? 'image/png' : 'image/jpeg'];
    }
}
