<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\RushCare\Models\PackUnit;
use Botble\RushCare\Models\Product;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase 5 exit gate, machine half: a brand-new owner goes from sign-up to a sale synced from a paired
 * phone, through the real routes only, and the setup checklist ends with every step done.
 * The human half (under 30 minutes with a real phone) is timed in the pilot.
 */
class OnboardingDryRunTest extends FeatureTestCase
{
    public function test_sign_up_to_first_synced_sale(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Cache::flush();
        $product = Product::query()->create(['name' => 'Dry run paracetamol '.Str::random(5), 'drug_class' => 'C', 'base_unit' => 'tablet', 'reviewed_at' => now()]);
        PackUnit::query()->create(['product_id' => $product->id, 'name' => 'strip', 'base_units' => 10]);

        // 1. Sign up.
        $email = 'dryrun'.uniqid().'@rushcare.test';
        $this->post(route('rush-care.signup.store'), [
            'name' => 'Kemigisa Ruth', 'email' => $email, 'password' => 'Dry-run-pass-2027', 'password_confirmation' => 'Dry-run-pass-2027',
            'shop_name' => 'Kyenjojo Drug Shop', 'outlet_type' => 'drug_shop', 'district' => 'Kyenjojo', 'closing_time' => '20:00', 'consent' => 1,
        ])->assertRedirect(route('rush-care.counter.owner'));
        $this->get(route('rush-care.counter.owner'))->assertOk()->assertSee('5 steps left');
        $shopId = (string) DB::table('rc_shops')->where('name', 'Kyenjojo Drug Shop')->value('id');

        // 2. Import opening stock.
        $expiry = now('Africa/Kampala')->addYear()->format('d/m/Y');
        $csv = "Product,Price UGX,Reorder level,Batch no,Expiry date,Qty,Unit cost UGX\n{$product->name},200,20,KY-01,{$expiry},500,120\n";
        $this->post(route('rush-care.counter.import.upload'), ['file' => UploadedFile::fake()->createWithContent('stock.csv', $csv)])->assertRedirect();
        $this->post(route('rush-care.counter.import.confirm'))->assertRedirect(route('rush-care.counter.stock'));

        // 3. Add an attendant.
        $this->post(route('rush-care.counter.team.staff'), ['name' => 'Ateenyi', 'role' => 'attendant', 'pin' => '4826'])->assertRedirect();

        // 4. Pair the counter phone: the owner gets a code, the phone swaps it for a token.
        $code = $this->post(route('rush-care.counter.team.devices'), ['label' => 'Shop phone'])->assertRedirect()->getSession()->get('rc_pair_code');
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $code);
        $owner = Auth::user();
        Auth::logout();
        $token = $this->postJson(route('rush-care.api.pair'), ['code' => $code])->assertOk()->json('token');

        // 5. The phone pulls the catalog and pushes a sale with its token only.
        $pull = $this->withToken($token)->getJson(route('rush-care.api.sync.pull'))->assertOk();
        $item = collect($pull->json('products'))->firstWhere('name', $product->name);
        $this->assertNotNull($item, 'imported product reaches the phone');
        $batchId = $item['batches'][0]['id'];
        $saleId = (string) Str::uuid7();
        $this->withToken($token)->postJson(route('rush-care.api.sync.push'), ['sales' => [[
            'id' => $saleId, 'occurred_at' => now()->toIso8601String(),
            'staff_id' => $pull->json('staff.0.id'),
            'lines' => [['id' => (string) Str::uuid7(), 'shop_product_id' => $item['id'], 'batch_id' => $batchId, 'qty_base_units' => 10, 'unit_price_ugx' => 200]],
            'payments' => [['id' => (string) Str::uuid7(), 'method' => 'cash', 'amount_ugx' => 2000, 'tendered_ugx' => 2000]],
        ]]])->assertOk()->assertJsonPath('accepted.0', $saleId);
        $this->assertSame($shopId, DB::table('rc_sales')->where('id', $saleId)->value('shop_id'));

        // 6. Evening summary phone, then the checklist is all done.
        $this->app['auth']->forgetGuards();
        $this->actingAs($owner);
        $this->post(route('rush-care.counter.summary-phone'), ['summary_phone' => '0772000111'])->assertRedirect();
        $this->get(route('rush-care.counter.owner'))->assertOk()->assertSee('All done')->assertSee('Finish setup');
    }
}
