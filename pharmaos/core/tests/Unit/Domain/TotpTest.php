<?php

namespace Tests\Unit\Domain;

use App\Domain\Auth\Totp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    // RFC 6238 Appendix B, SHA1, secret ASCII "12345678901234567890".
    private const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public static function rfcVectors(): array
    {
        return [[59, '94287082'], [1111111109, '07081804'], [1111111111, '14050471'],
            [1234567890, '89005924'], [2000000000, '69279037'], [20000000000, '65353130']];
    }

    #[DataProvider('rfcVectors')]
    public function test_matches_rfc_6238_vectors(int $time, string $expected): void
    {
        $this->assertSame($expected, Totp::code(self::SECRET, $time, 8));
    }

    public function test_base32_round_trip(): void
    {
        $this->assertSame(self::SECRET, Totp::base32Encode('12345678901234567890'));
        $bytes = random_bytes(20);
        $this->assertSame($bytes, Totp::base32Decode(Totp::base32Encode($bytes)));
    }

    public function test_verify_allows_one_step_of_drift_but_not_more(): void
    {
        $code = Totp::code(self::SECRET, 1_000_000);
        $this->assertTrue(Totp::verify(self::SECRET, $code, 1_000_000 + 30));
        $this->assertFalse(Totp::verify(self::SECRET, $code, 1_000_000 + 90));
        $this->assertFalse(Totp::verify(self::SECRET, 'abcdef', 1_000_000));
    }

    public function test_generated_secrets_are_valid_base32(): void
    {
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', Totp::generateSecret());
    }
}
