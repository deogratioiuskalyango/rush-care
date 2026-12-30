<?php

namespace Botble\RushCare\Services;

use Botble\ACL\Models\Role;
use Botble\ACL\Models\User;
use Botble\ACL\Services\ActivateUserService;
use Botble\RushCare\Models\AuditLog;
use Botble\RushCare\Models\Membership;
use Botble\RushCare\Models\Org;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Support\ShopContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A new owner: Botble user with the Shop owner role, their org, first shop and owner membership,
 * in one transaction so a half-made account can't exist.
 */
class OwnerSignupService
{
    public const ROLE_SLUG = 'shop-owner';

    /** Owners get Rush Care screens only; TenantConsoleOnly keeps them off CMS pages. */
    public const OWNER_PERMISSIONS = ['rush-care.index' => true, 'rush-care.owner' => true];

    public function __construct(private readonly ActivateUserService $activate, private readonly ShopContext $context) {}

    /** Six characters without look-alikes (0/O, 1/I/L), easy to read out over the phone. */
    public static function referralCode(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (Shop::query()->where('referral_code', $code)->exists());

        return $code;
    }

    /** The shop whose code was used; unknown codes are ignored, not an error. */
    private static function referrer(?string $code): ?string
    {
        $code = strtoupper(trim((string) $code));

        return $code === '' ? null : Shop::query()->where('referral_code', $code)->value('id');
    }

    /**
     * @param  array{name: string, email: string, password: string, shop_name: string, outlet_type: string,
     *               district: string, closing_time: string, nda_licence_no?: ?string, ref?: ?string}  $data
     */
    public function register(array $data): User
    {
        return DB::transaction(function () use ($data): User {
            [$first, $last] = $this->splitName($data['name']);

            $user = new User;
            $user->forceFill([
                'first_name' => $first,
                'last_name' => $last,
                'username' => $this->username($data['email']),
                'email' => Str::lower($data['email']),
                'password' => $data['password'],
                'permissions' => self::OWNER_PERMISSIONS,
            ])->save();
            $this->activate->activate($user);
            $user->roles()->attach($this->ownerRole($user->id)->id);

            $org = Org::query()->create(['name' => $data['shop_name'], 'owner_user_id' => $user->id]);
            $shop = Shop::query()->create([
                'org_id' => $org->id,
                'name' => $data['shop_name'],
                'outlet_type' => $data['outlet_type'],
                'district' => $data['district'],
                'closing_time' => $data['closing_time'],
                'nda_licence_no' => $data['nda_licence_no'] ?? null,
                'referral_code' => self::referralCode(),
                'referred_by_shop_id' => self::referrer($data['ref'] ?? null),
            ]);
            Membership::query()->create(['user_id' => $user->id, 'shop_id' => $shop->id, 'role' => 'owner']);
            app(BillingService::class)->subscription($shop); // free trial starts today

            // The new owner works in this shop from now on (same request: sign-up then redirect).
            $this->context->set($shop->id, 'owner');
            AuditLog::query()->create([
                'actor_type' => 'user', 'actor_id' => (string) $user->id, 'action' => 'shop.create',
                'subject_type' => 'shop', 'subject_id' => $shop->id, 'occurred_at' => now(),
                'after' => ['outlet_type' => $shop->outlet_type, 'district' => $shop->district],
            ]);

            return $user;
        });
    }

    /** Made on the first sign-up; $byUserId only fills the table's required created_by. */
    public function ownerRole(int $byUserId): Role
    {
        $role = Role::query()->where('slug', self::ROLE_SLUG)->first();

        if ($role instanceof Role) {
            return $role;
        }

        $role = new Role;
        $role->forceFill(['name' => 'Shop owner', 'slug' => self::ROLE_SLUG, 'permissions' => self::OWNER_PERMISSIONS,
            'description' => 'Rush Care shop owners: their own shops only.', 'is_default' => false,
            'created_by' => $byUserId, 'updated_by' => $byUserId])->save();

        return $role;
    }

    /** @return array{0: string, 1: string} */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [$name];

        return [$parts[0], $parts[1] ?? ''];
    }

    private function username(string $email): string
    {
        $base = Str::of(Str::before($email, '@'))->lower()->replaceMatches('/[^a-z0-9._-]/', '')->limit(40, '')->value() ?: 'owner';

        $candidate = $base;
        while (User::query()->where('username', $candidate)->exists()) {
            $candidate = $base.'-'.Str::lower(Str::random(4));
        }

        return $candidate;
    }
}
