<?php

namespace Botble\RushCare\Services;

use Botble\ACL\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Ported from IRON's LoginSecurityService: an emailed code when someone signs in from a device
 * this account hasn't trusted yet, and trusted devices.
 *
 * Codes: 6 digits, stored only as a hash, single use, 10 minutes, at most 5 wrong tries, a new code
 * no more than once a minute. A trusted device keeps a random token in an HttpOnly cookie; only its
 * SHA-256 is stored.
 */
class LoginSecurityService
{
    public const COOKIE = 'rc_td';

    public const SESSION_PENDING = 'rc_login_code_pending';

    public const SESSION_ACTIVITY = 'rc_last_activity';

    public const CODE_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_SECONDS = 60;

    /** @return array{email_code: bool, idle_minutes: int, trust_days: int} */
    public static function settings(): array
    {
        $c = (array) config('plugins.rush-care.rush-care.login');

        return [
            'email_code' => (bool) ($c['email_code'] ?? true),
            'idle_minutes' => max(0, min(720, (int) ($c['idle_minutes'] ?? 30))),
            'trust_days' => max(1, min(365, (int) ($c['trust_days'] ?? 90))),
        ];
    }

    public function isTrusted(User $user, Request $request): bool
    {
        $token = (string) $request->cookie(self::COOKIE);
        if ($token === '') {
            return false;
        }

        $id = DB::table('rc_trusted_devices')->where('user_id', $user->getKey())
            ->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->value('id');
        if ($id) {
            DB::table('rc_trusted_devices')->where('id', $id)->update(['last_used_at' => now()]);
        }

        return (bool) $id;
    }

    /** Create and email a code. Returns false if the last one went out under a minute ago. */
    public function sendCode(User $user, Request $request, bool $force = false): bool
    {
        $last = DB::table('rc_login_challenges')->where('user_id', $user->getKey())->whereNull('consumed_at')->latest('id')->first();
        if (! $force && $last && now()->diffInSeconds($last->created_at, true) < self::RESEND_SECONDS) {
            return false;
        }

        // Only the newest code works.
        DB::table('rc_login_challenges')->where('user_id', $user->getKey())->whereNull('consumed_at')->update(['consumed_at' => now()]);
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        DB::table('rc_login_challenges')->insert([
            'user_id' => $user->getKey(), 'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::CODE_MINUTES), 'ip_address' => $request->ip(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            // Code first in the subject so phones offer to copy it.
            Mail::send(['text' => 'plugins/rush-care::emails.login-code'], [
                'code' => $code, 'minutes' => self::CODE_MINUTES,
                'device' => $this->deviceLabel((string) $request->userAgent()),
                'time' => now('Africa/Kampala')->format('D j M, H:i'),
            ], fn ($m) => $m->to($user->email)->subject(trans('plugins/rush-care::auth.code.subject', ['code' => $code])));
        } catch (\Throwable $e) {
            report($e);

            throw new RuntimeException(trans('plugins/rush-care::auth.code.mail_failed'));
        }
        Log::info('Rush Care sign-in code sent', ['user_id' => $user->getKey(), 'ip' => $request->ip()]);

        return true;
    }

    /** @return true|string true on success, otherwise the message to show */
    public function verify(User $user, string $code, Request $request): bool|string
    {
        return DB::transaction(function () use ($user, $code, $request): bool|string {
            $row = DB::table('rc_login_challenges')->where('user_id', $user->getKey())->whereNull('consumed_at')->latest('id')->lockForUpdate()->first();

            if (! $row || now()->greaterThan($row->expires_at)) {
                return trans('plugins/rush-care::auth.code.expired');
            }
            if ($row->attempts >= self::MAX_ATTEMPTS) {
                return trans('plugins/rush-care::auth.code.too_many');
            }
            if (! Hash::check((string) preg_replace('/\D/', '', $code), $row->code_hash)) {
                DB::table('rc_login_challenges')->where('id', $row->id)->increment('attempts');
                Log::warning('Rush Care sign-in code wrong', ['user_id' => $user->getKey(), 'ip' => $request->ip()]);

                return trans('plugins/rush-care::auth.code.wrong');
            }

            DB::table('rc_login_challenges')->where('id', $row->id)->update(['consumed_at' => now(), 'updated_at' => now()]);

            return true;
        });
    }

    public function trustDevice(User $user, Request $request): void
    {
        $days = self::settings()['trust_days'];
        $token = Str::random(64);
        DB::table('rc_trusted_devices')->insert([
            'user_id' => $user->getKey(), 'token_hash' => hash('sha256', $token),
            'label' => $this->deviceLabel((string) $request->userAgent()),
            'last_used_at' => now(), 'expires_at' => now()->addDays($days), 'created_at' => now(), 'updated_at' => now(),
        ]);
        Cookie::queue(Cookie::make(self::COOKIE, $token, $days * 1440, null, null, $request->isSecure(), true, false, 'lax'));
    }

    public function deviceLabel(string $ua): string
    {
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Browser',
        };
        $os = match (true) {
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'unknown system',
        };

        return $browser.' on '.$os;
    }
}
