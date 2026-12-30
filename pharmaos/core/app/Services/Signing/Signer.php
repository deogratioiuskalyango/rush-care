<?php

namespace App\Services\Signing;

use App\Domain\Auth\Totp;
use App\Domain\Signing\Meaning;
use App\Domain\Signing\SegregationOfDuties;
use App\Domain\Support\CanonicalJson;
use App\Models\ESignature;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Electronic signatures: the signer re-authenticates in the same request, states a meaning, and
 * the signature is bound to a hash of the record as it was at that moment.
 */
class Signer
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string, list<string|null>>  $conflicts  people who may not sign (see SegregationOfDuties)
     */
    public function sign(User $signer, Model $record, Meaning $meaning, string $password, ?string $otp = null,
        ?string $comment = null, array $conflicts = []): ESignature
    {
        if (! Hash::check($password, $signer->password)) {
            throw new SignatureRefused('Password is wrong. The record was not signed.');
        }
        if ($signer->mfa_enabled && ($otp === null || ! Totp::verify($signer->mfa_secret, $otp, time()))) {
            throw new SignatureRefused('Enter a valid code from your authenticator app to sign.');
        }
        if ($why = SegregationOfDuties::refusal($signer->id, $conflicts)) {
            throw new SignatureRefused($why);
        }

        return DB::transaction(function () use ($signer, $record, $meaning, $comment) {
            $entityType = method_exists($record, 'auditEntityType') ? $record->auditEntityType() : $record->getTable();
            $sig = ESignature::create([
                'entity_type' => $entityType,
                'entity_id' => $record->getKey(),
                'record_hash' => self::recordHash($record->fresh() ?? $record), // as stored, not as in memory
                'meaning' => $meaning->value,
                'user_id' => $signer->id,
                'signer_name' => $signer->name,
                'signed_at' => now('UTC'),
                'comment' => $comment,
                'auth_method' => $signer->mfa_enabled ? 'password+totp' : 'password',
            ]);
            $this->audit->record($entityType, (string) $record->getKey(), 'signed', null,
                ['signature_id' => $sig->id, 'meaning' => $meaning->value, 'record_hash' => $sig->record_hash], $comment);

            return $sig;
        });
    }

    public static function recordHash(Model $record): string
    {
        return hash('sha256', CanonicalJson::encode(array_diff_key($record->getAttributes(), array_flip(['updated_at']))));
    }
}
