<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\ACL\Models\User;
use Botble\RushCare\Contracts\MessagingProvider;
use Botble\RushCare\Http\Controllers\Counter\CounterController;
use Botble\RushCare\Models\AuditLog;
use Botble\RushCare\Models\Batch;
use Botble\RushCare\Models\Consent;
use Botble\RushCare\Models\Customer;
use Botble\RushCare\Models\Prescription;
use Botble\RushCare\Models\Product;
use Botble\RushCare\Models\Recall;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Models\ShopProduct;
use Botble\RushCare\Models\StockMovement;
use Botble\RushCare\Services\OwnerControlService;
use Botble\RushCare\Services\PrivacyService;
use Botble\RushCare\Services\RecallService;
use Botble\RushCare\Services\StockService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Phase 4: recalls, prescriptions, controlled register, records exports, customer data rights. */
class SafetyAndRecordsTest extends FeatureTestCase
{
    private Shop $pharmacy;

    private User $owner;

    /** @var list<array{0: string, 1: string}> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->pharmacy = $this->makeShop(Shop::RETAIL_PHARMACY, 'Mpanga Pharmacy');
        $this->owner = $this->makeMember($this->pharmacy, 'owner');
        $this->app->instance(MessagingProvider::class, new class($this->sent) implements MessagingProvider
        {
            public function __construct(private array &$sent) {}

            public function send(string $phone, string $text): void
            {
                $this->sent[] = [$phone, $text];
            }
        });
    }

    /** @return array{0: ShopProduct, 1: Batch} */
    private function stock(Shop $shop, Product $product, string $batchNo, int $qty = 100, ?string $expiry = null): array
    {
        $this->context()->set($shop->id, 'owner');
        $item = ShopProduct::query()->firstOrCreate(['product_id' => $product->id], ['price_per_base_unit_ugx' => 200]);
        $batch = Batch::query()->create(['shop_product_id' => $item->id, 'batch_no' => $batchNo, 'expiry_date' => $expiry ?? now()->addYear()->toDateString(), 'unit_cost_ugx' => 120]);
        StockMovement::query()->create(['batch_id' => $batch->id, 'qty_base_units' => $qty, 'kind' => 'receive', 'occurred_at' => now()->subDay()]);
        $this->context()->clear();

        return [$item, $batch];
    }

    private function product(string $class = 'C', string $name = 'Ibuprofen 200 mg'): Product
    {
        return Product::query()->create(['name' => $name.' '.Str::random(4), 'drug_class' => $class, 'reviewed_at' => now()]);
    }

    /** @param  array<string, mixed>  $extra */
    private function push(User $user, ShopProduct $item, Batch $batch, int $qty = 2, array $extra = []): array
    {
        $id = (string) Str::uuid7();
        $res = $this->actingAs($user)->postJson(route('rush-care.counter.sync.push'), ['sales' => [[
            'id' => $id, 'occurred_at' => now()->toIso8601String(),
            'lines' => [['id' => (string) Str::uuid7(), 'shop_product_id' => $item->id, 'batch_id' => $batch->id, 'qty_base_units' => $qty, 'unit_price_ugx' => 200]],
            'payments' => [['id' => (string) Str::uuid7(), 'method' => 'cash', 'amount_ugx' => 200 * $qty, 'tendered_ugx' => 200 * $qty]],
        ] + $extra]])->assertOk()->json();
        $this->assertContains($id, $res['accepted'], 'a completed offline sale is never rejected');

        return [$id, $res['flagged'][$id] ?? []];
    }

    public function test_recall_blocks_matching_batches_in_every_shop_and_the_server_flags_a_sale_made_offline(): void
    {
        $product = $this->product();
        $drugShop = $this->makeShop(name: 'Kasese Road Drug Shop');
        $drugShop->forceFill(['summary_phone' => '+256700000001'])->save();
        [$itemA, $hitA] = $this->stock($this->pharmacy, $product, 'IBU-77');
        [, $missA] = $this->stock($this->pharmacy, $product, 'IBU-78');
        [, $hitB] = $this->stock($drugShop, $product, 'ibu-77');   // same batch, typed in lower case
        [, $otherProduct] = $this->stock($drugShop, $this->product(), 'IBU-77');

        $recall = app(RecallService::class)->issue($product->id, RecallService::batchList("IBU-77,\n IBU-77 "), 'https://www.nda.or.ug/recall-1', now()->toDateString(), null, 1);

        $this->assertSame(['IBU-77'], $recall->batch_nos);
        $this->assertSame(2, $recall->batches_blocked);
        $blocked = DB::table('rc_batches')->whereIn('id', [$hitA->id, $missA->id, $hitB->id, $otherProduct->id])->pluck('blocked_reason', 'id');
        $this->assertSame(['recalled', null, 'recalled', null], [$blocked[$hitA->id], $blocked[$missA->id], $blocked[$hitB->id], $blocked[$otherProduct->id]]);
        $this->assertSame($recall->id, DB::table('rc_batches')->where('id', $hitA->id)->value('recall_id'));
        $this->assertSame(1, DB::table('rc_audit_log')->where('shop_id', $drugShop->id)->where('action', 'recall.block')->count());

        // Owners with a summary phone are told; the pharmacy has none.
        $this->assertCount(1, $this->sent);
        $this->assertSame('+256700000001', $this->sent[0][0]);
        $this->assertStringContainsString('ibu-77', $this->sent[0][1]);

        // The phone learns of it on its next pull...
        $pulled = collect($this->actingAs($this->owner)->getJson(route('rush-care.counter.sync.pull'))->assertOk()->json('products'))
            ->firstWhere('id', $itemA->id);
        $this->assertSame('recalled', collect($pulled['batches'])->firstWhere('id', $hitA->id)['blocked_reason']);

        // ...and a sale made offline before that pull is kept but flagged.
        [, $flags] = $this->push($this->owner, $itemA, $hitA);
        $this->assertContains('rule_violation:recalled', $flags);
    }

    public function test_a_batch_already_under_recall_arrives_blocked_at_stock_in(): void
    {
        $product = $this->product();
        app(RecallService::class)->issue($product->id, ['LOT-9'], 'https://www.nda.or.ug/recall-2', now()->toDateString(), null, 1);
        $this->context()->set($this->pharmacy->id, 'owner');
        $item = ShopProduct::query()->create(['product_id' => $product->id, 'price_per_base_unit_ugx' => 200]);

        app(StockService::class)->receive(['shop_product_id' => $item->id, 'batch_no' => 'lot-9', 'expiry_date' => now()->addYear()->toDateString(), 'pack' => 'unit', 'qty' => 10, 'pack_cost_ugx' => 100], $this->owner->id);
        app(StockService::class)->receive(['shop_product_id' => $item->id, 'batch_no' => 'LOT-10', 'expiry_date' => now()->addYear()->toDateString(), 'pack' => 'unit', 'qty' => 10, 'pack_cost_ugx' => 100], $this->owner->id);

        $this->assertSame(['LOT-10' => null, 'lot-9' => 'recalled'], Batch::query()->orderBy('batch_no')->pluck('blocked_reason', 'batch_no')->all());
    }

    public function test_an_expired_batch_sold_offline_is_flagged_on_the_server(): void
    {
        [$item, $batch] = $this->stock($this->pharmacy, $this->product(), 'OLD-1', expiry: now('Africa/Kampala')->toDateString());
        [, $flags] = $this->push($this->owner, $item, $batch);

        $this->assertContains('rule_violation:expired', $flags);
    }

    public function test_prescription_is_stored_encrypted_shown_to_owner_with_an_audit_row_and_never_to_attendants(): void
    {
        [$item, $batch] = $this->stock($this->pharmacy, $this->product('B1', 'Ciprofloxacin 500 mg'), 'CIP-1');

        [$without, $flags] = $this->push($this->owner, $item, $batch);
        $this->assertContains('no_prescription', $flags);

        [$with, $flags] = $this->push($this->owner, $item, $batch, extra: ['prescription' => [
            'prescriber_name' => 'Dr Atuhaire Grace', 'prescriber_facility' => 'Fort Portal RRH', 'patient_name' => 'Kato Joseph', 'issued_on' => now()->toDateString(),
        ]]);
        $this->assertNotContains('no_prescription', $flags);

        $raw = DB::table('rc_prescriptions')->where('sale_id', $with)->first();
        $this->assertNotNull($raw);
        $this->assertStringNotContainsString('Kato', (string) $raw->patient_name);
        $this->assertStringNotContainsString('Atuhaire', (string) $raw->prescriber_name);
        $this->assertSame(0, DB::table('rc_prescriptions')->where('sale_id', $without)->count());

        $this->get(route('rush-care.counter.sale', $with))->assertOk()->assertSee('Kato Joseph')->assertSee('Fort Portal RRH');
        $this->assertSame(1, DB::table('rc_audit_log')->where('action', 'prescription.view')->where('subject_id', $raw->id)->count());

        $attendant = $this->makeMember($this->pharmacy, 'attendant');
        $this->actingAs($attendant)->get(route('rush-care.counter.sale', $with))->assertOk()->assertDontSee('Kato Joseph');
        $this->assertSame(1, DB::table('rc_audit_log')->where('shop_id', $this->pharmacy->id)->where('action', 'prescription.view')->count());
    }

    public function test_prescription_photo_is_encrypted_on_the_private_disk_and_each_view_is_logged(): void
    {
        Storage::fake('local');
        [$item, $batch] = $this->stock($this->pharmacy, $this->product('A', 'Morphine 10 mg'), 'MOR-1');
        [$sale] = $this->push($this->owner, $item, $batch, extra: ['prescription' => ['prescriber_name' => 'Dr Bwambale', 'patient_name' => 'Asiimwe Ruth', 'issued_on' => now()->toDateString()]]);
        $png = UploadedFile::fake()->image('rx.png', 20, 20);
        $bytes = (string) file_get_contents($png->getRealPath());

        $attendant = $this->makeMember($this->pharmacy, 'attendant');
        $this->actingAs($attendant)->post(route('rush-care.counter.sale.rx.upload', $sale), ['photo' => $png])->assertForbidden();

        $this->actingAs($this->owner)->post(route('rush-care.counter.sale.rx.upload', $sale), ['photo' => $png])->assertRedirect();
        $this->context()->set($this->pharmacy->id, 'owner');
        $path = (string) Prescription::query()->where('sale_id', $sale)->value('photo_path');
        $this->context()->clear();
        Storage::disk('local')->assertExists($path);
        $this->assertStringNotContainsString($bytes, (string) Storage::disk('local')->get($path));
        $this->assertStringNotContainsString('public', $path);

        $this->get(route('rush-care.counter.sale.rx.photo', $sale))->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame($bytes, $this->get(route('rush-care.counter.sale.rx.photo', $sale))->getContent());
        $this->post(route('rush-care.counter.sale.rx.upload', $sale), ['photo' => UploadedFile::fake()->image('rx2.png', 30, 30)])->assertRedirect();
        Storage::disk('local')->assertExists($path); // the earlier photo stays: it is part of the record
        $this->assertSame(2, AuditLog::query()->withoutGlobalScopes()->where('shop_id', $this->pharmacy->id)->where('action', 'prescription.view')->whereJsonContains('after->what', 'photo')->count());
        $this->actingAs($attendant)->get(route('rush-care.counter.sale.rx.photo', $sale))->assertForbidden();
    }

    public function test_controlled_register_and_record_exports(): void
    {
        [$item, $batch] = $this->stock($this->pharmacy, $this->product('A', 'Pethidine 50 mg'), 'PET-1', qty: 50);
        $this->stock($this->pharmacy, $this->product('C', '=HYPERLINK("x")'), 'X-1');
        $this->push($this->owner, $item, $batch, qty: 3);
        $range = ['from' => now('Africa/Kampala')->subDays(3)->toDateString(), 'to' => now('Africa/Kampala')->toDateString()];

        $csv = $this->get(route('rush-care.counter.records.download', $range + ['type' => 'controlled', 'format' => 'csv']))->assertOk()->streamedContent();
        $lines = array_values(array_filter(explode("\n", trim(substr($csv, 3)))));
        $this->assertStringStartsWith('Product,Date,Movement', $lines[0]);
        $this->assertCount(4, $lines); // heading, opening balance, receive, sale
        $this->assertStringEndsWith(',0', $lines[1]);   // opening balance 0
        $this->assertStringEndsWith(',50,50', $lines[2]);
        $this->assertStringEndsWith(',-3,47', $lines[3]);

        foreach (['sales', 'purchases', 'prescriptions', 'removed'] as $type) {
            $this->get(route('rush-care.counter.records.download', $range + ['type' => $type, 'format' => 'csv']))->assertOk();
        }
        $purchases = $this->get(route('rush-care.counter.records.download', $range + ['type' => 'purchases', 'format' => 'csv']))->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $purchases, 'formula cells are neutralised');

        $pdf = $this->get(route('rush-care.counter.records.download', $range + ['type' => 'controlled', 'format' => 'pdf']))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
        $this->assertSame(7, DB::table('rc_audit_log')->where('shop_id', $this->pharmacy->id)->where('action', 'records.export')->count(), 'every download is logged');

        $this->get(route('rush-care.counter.records.download', ['type' => 'sales', 'from' => '2025-01-01', 'to' => '2026-12-31', 'format' => 'csv']))->assertSessionHasErrors('to');
        $attendant = $this->makeMember($this->pharmacy, 'attendant');
        $this->actingAs($attendant)->get(route('rush-care.counter.records'))->assertForbidden();
        $this->actingAs($attendant)->get(route('rush-care.counter.records.download', $range + ['type' => 'prescriptions', 'format' => 'csv']))->assertForbidden();
    }

    public function test_customer_export_and_erase_keep_the_ledger_and_record_consent_history(): void
    {
        [$item, $batch] = $this->stock($this->pharmacy, $this->product(), 'IBU-1');
        $customer = ['id' => (string) Str::uuid7(), 'name' => 'Mugisha Robert', 'phone' => '+256772123456'];
        $id = (string) Str::uuid7();
        $this->actingAs($this->owner)->postJson(route('rush-care.counter.sync.push'), ['sales' => [[
            'id' => $id, 'occurred_at' => now()->toIso8601String(), 'customer' => $customer,
            'lines' => [['id' => (string) Str::uuid7(), 'shop_product_id' => $item->id, 'batch_id' => $batch->id, 'qty_base_units' => 5, 'unit_price_ugx' => 200]],
            'payments' => [['id' => (string) Str::uuid7(), 'method' => 'credit', 'amount_ugx' => 1000]],
        ]]])->assertOk();

        $this->context()->set($this->pharmacy->id, 'owner');
        $row = Customer::query()->findOrFail($customer['id']);
        app(OwnerControlService::class)->setConsent($row, true, null, $this->owner->id);
        app(OwnerControlService::class)->setConsent($row, false, null, $this->owner->id);
        $this->assertSame(1, Consent::query()->whereNotNull('revoked_at')->count());
        $this->context()->clear();

        $export = $this->get(route('rush-care.counter.customer.export', $customer['id']))->assertOk()->json();
        $this->assertSame('Mugisha Robert', $export['customer']['name']);
        $this->assertSame(1000, $export['balance_owed_ugx']);
        $this->assertCount(1, $export['credit_sales']);
        $this->assertCount(1, $export['consents']);

        $this->post(route('rush-care.counter.customer.erase', $customer['id']), ['confirm' => 1])->assertSessionHasErrors('confirm');
        $this->post(route('rush-care.counter.customer.repay', $customer['id']), ['amount_ugx' => 1000, 'method' => 'cash'])->assertRedirect();
        $this->post(route('rush-care.counter.customer.erase', $customer['id']), [])->assertSessionHasErrors('confirm');
        $this->post(route('rush-care.counter.customer.erase', $customer['id']), ['confirm' => 1])->assertRedirect(route('rush-care.counter.credit'));

        $erased = DB::table('rc_customers')->where('id', $customer['id'])->first();
        $this->assertSame(PrivacyService::ERASED_NAME, $erased->name);
        $this->assertNull($erased->phone);
        $this->assertNotNull($erased->erased_at);
        $this->assertSame(1, DB::table('rc_sales')->where('id', $id)->where('customer_id', $customer['id'])->count(), 'the sale stays');
        $this->assertSame(0, DB::table('rc_audit_log')->where('action', 'customer.erase')->whereNotNull('after')->count(), 'no personal data in the audit row');
        $this->assertNotContains($customer['id'], collect($this->getJson(route('rush-care.counter.sync.pull'))->json('customers'))->pluck('id')->all());

        $attendant = $this->makeMember($this->pharmacy, 'attendant');
        $this->actingAs($attendant)->get(route('rush-care.counter.customer.export', $customer['id']))->assertForbidden();
    }

    public function test_retention_is_off_by_default_and_erases_only_settled_inactive_customers(): void
    {
        $this->artisan('rush-care:retention')->expectsOutputToContain('Retention is off')->assertSuccessful();

        $this->context()->set($this->pharmacy->id, 'owner');
        $old = Customer::query()->create(['name' => 'Old Customer', 'phone' => '+256700000009']);
        $new = Customer::query()->create(['name' => 'New Customer']);
        DB::table('rc_customers')->where('id', $old->id)->update(['created_at' => now()->subYears(6)]);
        $this->context()->clear();
        config(['plugins.rush-care.rush-care.retention.customer_years' => 5]);

        $this->artisan('rush-care:retention --dry-run')->expectsOutputToContain('Would erase 1')->assertSuccessful();
        $this->assertSame('Old Customer', DB::table('rc_customers')->where('id', $old->id)->value('name'));
        $this->artisan('rush-care:retention')->expectsOutputToContain('Erased 1')->assertSuccessful();
        $this->assertSame(PrivacyService::ERASED_NAME, DB::table('rc_customers')->where('id', $old->id)->value('name'));
        $this->assertSame('New Customer', DB::table('rc_customers')->where('id', $new->id)->value('name'));
    }

    public function test_privacy_notice_is_public_and_antibiotic_prompt_is_gated_by_sign_off(): void
    {
        $this->get(route('rush-care.counter.privacy'))->assertOk()->assertSee('Personal Data Protection Office');

        $this->app->detectEnvironment(fn () => 'production');
        config(['plugins.rush-care.rush-care.clinical.amr_prompt_approved' => false]);
        $this->assertFalse(CounterController::amrPromptOn());
        config(['plugins.rush-care.rush-care.clinical.amr_prompt_approved' => true]);
        $this->assertTrue(CounterController::amrPromptOn());
    }

    public function test_another_shop_cannot_reach_this_shops_health_or_customer_data(): void
    {
        Storage::fake('local');
        [$item, $batch] = $this->stock($this->pharmacy, $this->product('B1', 'Ciprofloxacin 500 mg'), 'CIP-9');
        [$sale] = $this->push($this->owner, $item, $batch, extra: [
            'prescription' => ['prescriber_name' => 'Dr Kugonza', 'patient_name' => 'Nyakato Ann', 'issued_on' => now()->toDateString()],
            'customer' => ['id' => $cust = (string) Str::uuid7(), 'name' => 'Nyakato Ann', 'phone' => null],
        ]);
        $this->post(route('rush-care.counter.sale.rx.upload', $sale), ['photo' => UploadedFile::fake()->image('rx.jpg')])->assertRedirect();

        $other = $this->makeShop(Shop::RETAIL_PHARMACY, 'Other Pharmacy');
        $intruder = $this->makeMember($other, 'owner');
        $this->actingAs($intruder);
        $this->get(route('rush-care.counter.sale', $sale))->assertNotFound();
        $this->get(route('rush-care.counter.sale.rx.photo', $sale))->assertNotFound();
        $this->get(route('rush-care.counter.customer.export', $cust))->assertNotFound();
        $this->post(route('rush-care.counter.customer.erase', $cust), ['confirm' => 1])->assertNotFound();
        $range = ['from' => now('Africa/Kampala')->subDay()->toDateString(), 'to' => now('Africa/Kampala')->toDateString(), 'format' => 'csv'];
        foreach (['prescriptions', 'sales', 'controlled'] as $type) {
            $csv = $this->get(route('rush-care.counter.records.download', $range + ['type' => $type]))->assertOk()->streamedContent();
            $this->assertStringNotContainsString('Nyakato', $csv);
            $this->assertStringNotContainsString('Ciprofloxacin', $csv);
        }
        $this->assertSame(0, DB::table('rc_audit_log')->where('shop_id', $other->id)->where('action', 'prescription.view')->count());
    }

    public function test_admin_enters_a_recall_through_the_screen_and_shop_staff_cannot(): void
    {
        $product = $this->product();
        [, $batch] = $this->stock($this->pharmacy, $product, 'AD-1');
        $admin = $this->makeMember($this->pharmacy, 'owner');
        $admin->forceFill(['super_user' => 1])->save();
        $form = ['product_id' => $product->id, 'batch_nos' => "AD-1\nAD-2", 'source_url' => 'https://www.nda.or.ug/notice', 'issued_on' => now()->toDateString()];

        $this->actingAs($admin)->get(route('rush-care.recalls.index'))->assertOk()->assertSee('Save recall and block batches');
        $this->post(route('rush-care.recalls.store'), ['source_url' => 'http://insecure.example'] + $form)->assertSessionHasErrors('source_url');
        $this->post(route('rush-care.recalls.store'), $form)->assertRedirect(route('rush-care.recalls.index'))->assertSessionHas('rc_ok');
        $this->assertSame('recalled', DB::table('rc_batches')->where('id', $batch->id)->value('blocked_reason'));

        // Botble answers a missing permission with a redirect; what matters is that nothing is saved.
        $this->actingAs($this->owner)->post(route('rush-care.recalls.store'), $form)->assertRedirect();
        $this->assertSame(1, Recall::query()->count());
    }
}
