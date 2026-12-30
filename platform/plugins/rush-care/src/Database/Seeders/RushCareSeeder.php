<?php

namespace Botble\RushCare\Database\Seeders;

use Botble\ACL\Models\User;
use Botble\ACL\Services\ActivateUserService;
use Botble\RushCare\Models\Batch;
use Botble\RushCare\Models\Membership;
use Botble\RushCare\Models\PackUnit;
use Botble\RushCare\Models\Product;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Models\ShopProduct;
use Botble\RushCare\Models\StockMovement;
use Botble\RushCare\Models\Supplier;
use Botble\RushCare\Support\ShopContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo data for the counter. Local DB only.
 *
 * NEEDS PHARMACIST REVIEW: every drug class and antimicrobial flag below is a placeholder
 * (reviewed_by = null). Where we are not sure of the class, the product is UNCLASSIFIED,
 * which blocks it in drug shops until a pharmacist sets it (Human task 7).
 */
class RushCareSeeder extends Seeder
{
    private const REVIEW = 'NEEDS PHARMACIST REVIEW';

    public function run(): void
    {
        // [name, generic, strength, form, class, antimicrobial, base unit, packs]
        $master = [
            ['Paracetamol 500 mg tablets', 'Paracetamol', '500 mg', 'tablet', 'C', false, 'tablet', ['strip' => 10, 'box' => 100]],
            ['Ibuprofen 200 mg tablets', 'Ibuprofen', '200 mg', 'tablet', 'C', false, 'tablet', ['strip' => 10, 'box' => 100]],
            ['Oral rehydration salts sachet', 'ORS', '20.5 g', 'powder', 'C', false, 'sachet', ['box' => 50]],
            ['Amoxicillin 500 mg capsules', 'Amoxicillin', '500 mg', 'capsule', 'UNCLASSIFIED', true, 'capsule', ['strip' => 10, 'box' => 100]],
            ['Amoxicillin + Clavulanic Acid 625 mg Film-coated Tablets', 'Co-amoxiclav', '625 mg', 'tablet', 'UNCLASSIFIED', true, 'tablet', ['strip' => 7, 'box' => 14]],
        ];

        $products = [];
        foreach ($master as [$name, $generic, $strength, $form, $class, $amr, $unit, $packs]) {
            $product = Product::query()->firstOrCreate(['name' => $name], [
                'generic_name' => $generic, 'strength' => $strength, 'form' => $form, 'drug_class' => $class,
                'is_antimicrobial' => $amr, 'base_unit' => $unit, 'review_note' => self::REVIEW,
            ]);
            foreach ($packs as $pack => $units) {
                PackUnit::query()->firstOrCreate(['product_id' => $product->id, 'name' => $pack], ['base_units' => $units]);
            }
            $products[$name] = $product;
        }

        $shop = Shop::query()->firstOrCreate(['name' => 'Rush Care Demo Drug Shop'], [
            'outlet_type' => Shop::DRUG_SHOP, 'district' => 'Kabarole', 'nda_licence_no' => null,
        ]);

        $userId = DB::table('users')->min('id');
        if ($userId) {
            Membership::query()->firstOrCreate(['user_id' => $userId, 'shop_id' => $shop->id], ['role' => 'owner']);
        }
        $this->devCounterUser($shop);

        $context = app(ShopContext::class);
        $context->set($shop->id, 'owner');
        if (ShopProduct::query()->exists()) {
            return; // demo stock already there
        }

        $supplier = Supplier::query()->create(['name' => 'Demo wholesaler']);
        $day = fn (int $days) => now('Africa/Kampala')->addDays($days)->toDateString();

        // [product or local name, price per unit, pack prices, reorder level, batches: [batch_no, expiry, cost, qty, blocked]]
        $stock = [
            ['Paracetamol 500 mg tablets', 100, ['strip' => 1000, 'box' => 9000], 50, [['PCM-2401', $day(200), 60, 300, null], ['PCM-2312', $day(40), 55, 40, null]]],
            ['Ibuprofen 200 mg tablets', 150, ['strip' => 1500], 30, [['IBU-2211', $day(-3), 80, 50, null]]],
            ['Oral rehydration salts sachet', 1000, ['box' => 45000], 20, [['ORS-0007', $day(300), 600, 30, 'recalled'], ['ORS-0011', $day(400), 600, 12, null]]],
            ['Amoxicillin 500 mg capsules', 300, ['strip' => 3500], 40, [['AMX-1180', $day(500), 180, 200, null]]],
            ['Amoxicillin + Clavulanic Acid 625 mg Film-coated Tablets', 2500, ['strip' => 17000], 14, [['CAM-0442', $day(365), 1700, 28, null]]],
            ['Cotton wool 100 g', 3000, null, 5, []],
            ['Disposable face masks', 500, null, 50, [['MASK-1', $day(700), 200, 150, null]]],
        ];

        foreach ($stock as [$name, $price, $packPrices, $reorder, $batches]) {
            $item = ShopProduct::query()->create([
                'product_id' => isset($products[$name]) ? $products[$name]->id : null,
                'local_name' => isset($products[$name]) ? null : $name,
                'price_per_base_unit_ugx' => $price, 'pack_prices' => $packPrices, 'reorder_level' => $reorder,
            ]);
            foreach ($batches as [$batchNo, $expiry, $cost, $qty, $blocked]) {
                $batch = Batch::query()->create([
                    'shop_product_id' => $item->id, 'batch_no' => $batchNo, 'expiry_date' => $expiry,
                    'unit_cost_ugx' => $cost, 'supplier_id' => $supplier->id, 'blocked_reason' => $blocked,
                ]);
                StockMovement::query()->create([
                    'batch_id' => $batch->id, 'qty_base_units' => $qty, 'kind' => 'receive',
                    'ref_type' => 'seed', 'occurred_at' => now(), 'user_id' => $userId,
                ]);
            }
        }

        $context->clear();
    }

    /**
     * Local only: a test owner for checking the counter in a browser
     * (counter.dev@rushcare.test). Set RUSH_CARE_DEV_PASSWORD in your own .env first;
     * no password, no user.
     */
    private function devCounterUser(Shop $shop): void
    {
        $password = config('plugins.rush-care.rush-care.dev_password');
        if (! app()->environment('local') || blank($password)) {
            return;
        }

        $found = User::query()->where('email', 'counter.dev@rushcare.test')->first();
        $user = $found instanceof User ? $found : new User;
        if (! $user->exists) {
            $user->forceFill([
                'first_name' => 'Counter', 'last_name' => 'Dev', 'username' => 'counter-dev',
                'email' => 'counter.dev@rushcare.test', 'password' => $password,
            ])->save();
        }
        app(ActivateUserService::class)->activate($user);
        Membership::query()->firstOrCreate(['user_id' => $user->id, 'shop_id' => $shop->id], ['role' => 'owner']);
    }
}
