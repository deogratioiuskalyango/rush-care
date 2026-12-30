<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\ACL\Models\User;
use Botble\ACL\Services\ActivateUserService;
use Botble\RushCare\Models\Membership;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Support\ShopContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Runs against the local dev database and rolls back after each test.
 * Never point DB_DATABASE at real data when running these.
 */
abstract class FeatureTestCase extends TestCase
{
    use DatabaseTransactions;

    public function createApplication()
    {
        $app = require dirname(__DIR__, 5).'/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function context(): ShopContext
    {
        return $this->app->make(ShopContext::class);
    }

    protected function makeShop(string $type = Shop::DRUG_SHOP, string $name = 'Test shop'): Shop
    {
        return Shop::query()->create(['name' => $name, 'outlet_type' => $type]);
    }

    /** An activated admin-panel user with a role in the shop. */
    protected function makeMember(Shop $shop, string $role): User
    {
        $user = new User;
        $user->forceFill([
            'first_name' => ucfirst($role), 'last_name' => 'Test', 'username' => uniqid('rc-'.$role.'-'),
            'email' => uniqid('rc-'.$role.'-').'@rushcare.test', 'password' => bin2hex(random_bytes(8)),
        ])->save();
        app(ActivateUserService::class)->activate($user);
        Membership::query()->create(['user_id' => $user->id, 'shop_id' => $shop->id, 'role' => $role]);

        return $user;
    }
}
