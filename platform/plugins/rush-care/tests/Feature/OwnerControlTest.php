<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\ACL\Models\User;
use Botble\RushCare\Contracts\MessagingProvider;
use Botble\RushCare\Domain\BusinessDate;
use Botble\RushCare\Models\AuditLog;
use Botble\RushCare\Models\Batch;
use Botble\RushCare\Models\ClosingCount;
use Botble\RushCare\Models\CreditRepayment;
use Botble\RushCare\Models\Customer;
use Botble\RushCare\Models\DailySummary;
use Botble\RushCare\Models\Product;
use Botble\RushCare\Models\Sale;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Models\ShopProduct;
use Botble\RushCare\Models\StockMovement;
use Botble\RushCare\Services\EveningSummaryService;
use Botble\RushCare\Services\SaleIngestService;
use Botble\RushCare\Services\SaleVoidService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Str;
use LogicException;

/** Phase 3: adjustments, cash count, credit book with consent, activity and the evening summary. */
class OwnerControlTest extends FeatureTestCase
{
    private Shop $shop;

    private User $owner;

    /** @var list<array{0: string, 1: string}> messages "sent" in this test */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->shop = $this->makeShop(name: 'Kasese Road Drug Shop');
        $this->owner = $this->makeMember($this->shop, 'owner');
        $this->app->instance(MessagingProvider::class, new class($this->sent) implements MessagingProvider
        {
            public function __construct(private array &$sent) {}

            public function send(string $phone, string $text): void
            {
                $this->sent[] = [$phone, $text];
            }
        });
    }

    private function today(): string
    {
        return BusinessDate::of(now(), 'Africa/Kampala');
    }

    /** @return array{0: ShopProduct, 1: Batch} */
    private function stocked(int $qty = 500, bool $antimicrobial = false, int $reorder = 0, ?string $expiry = null): array
    {
        $this->context()->set($this->shop->id, 'owner');
        $product = Product::query()->create(['name' => 'Item '.Str::random(5), 'drug_class' => 'C', 'is_antimicrobial' => $antimicrobial]);
        $item = ShopProduct::query()->create(['product_id' => $product->id, 'price_per_base_unit_ugx' => 100, 'reorder_level' => $reorder]);
        $batch = Batch::query()->create(['shop_product_id' => $item->id, 'batch_no' => Str::upper(Str::random(6)), 'expiry_date' => $expiry ?? now()->addYear()->toDateString(), 'unit_cost_ugx' => 60]);
        StockMovement::query()->create(['batch_id' => $batch->id, 'qty_base_units' => $qty, 'kind' => 'receive', 'occurred_at' => now()]);
        $this->context()->clear();

        return [$item, $batch];
    }

    /** One sale through the real ingest path. @param list<array{0: string, 1: int, 2?: int|null, 3?: string|null}> $pays [method, amount, tendered, ref] */
    private function sale(ShopProduct $item, Batch $batch, int $qty, array $pays, int $discount = 0, ?array $customer = null): string
    {
        $id = (string) Str::uuid7();
        $this->context()->set($this->shop->id, 'owner');
        app(SaleIngestService::class)->ingest([[
            'id' => $id, 'occurred_at' => now()->toIso8601String(), 'discount_ugx' => $discount,
            'discount_reason' => $discount > 0 ? 'Regular' : null, 'customer' => $customer,
            'lines' => [['id' => (string) Str::uuid7(), 'shop_product_id' => $item->id, 'batch_id' => $batch->id, 'qty_base_units' => $qty, 'unit_price_ugx' => 100, 'line_total_ugx' => null]],
            'payments' => array_map(fn ($p) => ['id' => (string) Str::uuid7(), 'method' => $p[0], 'amount_ugx' => $p[1], 'tendered_ugx' => $p[2] ?? null, 'reference' => $p[3] ?? null], $pays),
        ]], $this->owner->id);
        $this->context()->clear();

        return $id;
    }

    public function test_seeded_day_summary_matches_hand_calculated_figures(): void
    {
        // After EveningSummary::STALE_AFTER (15:00), or a sync "now" counts as stale and the test fails before 15:00.
        $this->travelTo(now('Africa/Kampala')->setTime(16, 0));
        [$pcm, $pcmBatch] = $this->stocked(500, reorder: 450);              // goes low after the sales
        [$amx, $amxBatch] = $this->stocked(100, antimicrobial: true);
        $this->stocked(20, expiry: now()->addDays(40)->toDateString());     // expiring within 90 days
        $customer = ['id' => (string) Str::uuid7(), 'name' => 'Mugisha', 'phone' => null];

        $this->sale($pcm, $pcmBatch, 20, [['cash', 2000, 5000]]);                         // cash 2,000 (change 3,000)
        $this->sale($pcm, $pcmBatch, 30, [['cash', 2000, 2000], ['mtn_momo', 1000, null, 'MP1']]); // split
        $this->sale($amx, $amxBatch, 10, [['airtel_money', 1000, null, 'AT9']]);          // antimicrobial
        $this->sale($pcm, $pcmBatch, 15, [['credit', 1300]], discount: 200, customer: $customer); // 1,500 − 200 on credit
        $voided = $this->sale($pcm, $pcmBatch, 40, [['cash', 4000, 4000]]);               // voided below

        $this->context()->set($this->shop->id, 'owner');
        app(SaleVoidService::class)->void(Sale::query()->findOrFail($voided), 'Wrong item', $this->owner->id);
        $this->context()->clear();

        $this->actingAs($this->owner)->post(route('rush-care.counter.customer.repay', $customer['id']), ['amount_ugx' => 500, 'method' => 'cash'])->assertRedirect();
        $this->post(route('rush-care.counter.adjust.store', $pcmBatch->id), ['reason' => 'breakage', 'qty' => 5])->assertRedirect();
        // Expected cash by hand: 2,000 + 2,000 (voided 4,000 left out) + 500 repaid = 4,500. Counted 4,000 → short 500.
        $this->post(route('rush-care.counter.close.store'), ['counted_ugx' => 4000])->assertRedirect()->assertSessionHas('rc_count.variance', -500);

        $p = app(EveningSummaryService::class)->build($this->shop->id, $this->today());

        $this->assertSame([4, 7300], [$p['sales_count'], $p['sales_total']]);  // 2,000 + 3,000 + 1,000 + 1,300
        $this->assertSame([4000, 2000, 1300], [$p['cash'], $p['momo'], $p['credit']]);
        $this->assertSame([4500, 4000, -500, 'short'], [$p['cash_expected'], $p['cash_counted'], $p['cash_variance'], $p['cash_status']]);
        $this->assertSame(['count' => 1, 'total' => 4000], $p['voids']);
        $this->assertSame(['count' => 1, 'total' => 200], $p['discounts']);
        $this->assertSame(1, $p['adjustments']);
        $this->assertSame(1, $p['expiring_90']);
        $this->assertSame(800, $p['credit_owed']);                             // 1,300 − 500
        $this->assertSame(1, $p['antimicrobial_sales']);
        $this->assertSame(0, $p['oversold']);
        $this->assertCount(1, $p['low_stock']);                                // 500 − 65 sold − 5 broken = 430 ≤ 450
        $this->assertFalse($p['stale']);
    }

    public function test_summary_goes_once_after_closing_time_and_waits_without_a_phone(): void
    {
        $this->shop->forceFill(['closing_time' => '00:00:00', 'summary_phone' => '+256772000111'])->save();
        $quiet = $this->makeShop(name: 'No phone shop');
        $quiet->forceFill(['closing_time' => '00:00:00'])->save();
        $late = $this->makeShop(name: 'Closes late');
        $late->forceFill(['closing_time' => '23:59:59', 'summary_phone' => '+256772000222'])->save();

        $this->artisan('rush-care:evening-summaries')->assertSuccessful();
        $this->artisan('rush-care:evening-summaries')->assertSuccessful(); // the next 15-minute run

        $mine = array_values(array_filter($this->sent, fn ($m) => $m[0] === '+256772000111'));
        $this->assertCount(1, $mine);
        $this->assertStringContainsString('Rush Care: Kasese Road Drug Shop', $mine[0][1]);
        $this->assertSame([], array_filter($this->sent, fn ($m) => $m[0] === '+256772000222'));

        $this->context()->set($this->shop->id, 'owner');
        $this->assertSame('whatsapp', DailySummary::query()->firstOrFail()->channel);
        $this->context()->set($quiet->id, 'owner');
        $this->assertSame('none', DailySummary::query()->firstOrFail()->channel);
        $this->context()->clear();
    }

    public function test_falls_back_to_sms_when_whatsapp_fails(): void
    {
        $this->shop->forceFill(['summary_phone' => '+256772000111'])->save();
        $calls = 0;
        $this->app->instance(MessagingProvider::class, new class($calls, $this->sent) implements MessagingProvider
        {
            public function __construct(private int &$calls, private array &$sent) {}

            public function send(string $phone, string $text): void
            {
                if ($this->calls++ === 0) {
                    throw new \RuntimeException('template not approved');
                }
                $this->sent[] = [$phone, $text];
            }
        });

        $this->assertSame('sent', app(EveningSummaryService::class)->send($this->shop->id, $this->today()));
        $this->assertCount(1, $this->sent);
        $this->assertLessThanOrEqual(306, strlen($this->sent[0][1]));
        $this->context()->set($this->shop->id, 'owner');
        $this->assertSame('sms', DailySummary::query()->firstOrFail()->channel);
        $this->context()->clear();
    }

    public function test_credit_reminder_refuses_without_consent_and_sends_with_it(): void
    {
        [$item, $batch] = $this->stocked();
        $id = (string) Str::uuid7();
        $this->sale($item, $batch, 10, [['credit', 1000]], customer: ['id' => $id, 'name' => 'Akiiki', 'phone' => '0772123456']);

        $this->actingAs($this->owner)->post(route('rush-care.counter.customer.remind', $id))->assertSessionHasErrors('remind');
        $this->assertSame([], $this->sent);

        $this->post(route('rush-care.counter.customer.consent', $id), ['consent' => 1, 'phone' => '0772 123 456'])->assertRedirect();
        $this->post(route('rush-care.counter.customer.remind', $id))->assertSessionHasNoErrors();
        $this->assertSame('+256772123456', $this->sent[0][0]);
        $this->assertStringContainsString('UGX 1,000', $this->sent[0][1]);

        $this->post(route('rush-care.counter.customer.consent', $id), ['consent' => 0])->assertRedirect();
        $this->post(route('rush-care.counter.customer.remind', $id))->assertSessionHasErrors('remind');
        $this->assertCount(1, $this->sent);
    }

    public function test_repayments_cannot_exceed_balance_and_attendant_cannot_remind(): void
    {
        [$item, $batch] = $this->stocked();
        $id = (string) Str::uuid7();
        $this->sale($item, $batch, 10, [['credit', 1000]], customer: ['id' => $id, 'name' => 'Akiiki', 'phone' => null]);
        $attendant = $this->makeMember($this->shop, 'attendant');

        $this->actingAs($attendant)->post(route('rush-care.counter.customer.repay', $id), ['amount_ugx' => 1500, 'method' => 'cash'])->assertSessionHasErrors('amount_ugx');
        $this->post(route('rush-care.counter.customer.repay', $id), ['amount_ugx' => 600, 'method' => 'mtn_momo'])->assertSessionHasErrors('reference');
        $this->post(route('rush-care.counter.customer.repay', $id), ['amount_ugx' => 600, 'method' => 'cash'])->assertRedirect();
        $this->post(route('rush-care.counter.customer.remind', $id))->assertForbidden();
        $this->get(route('rush-care.counter.credit'))->assertOk()->assertSee('Akiiki')->assertSee('UGX 400');
    }

    public function test_adjustments_are_checked_audited_and_role_gated(): void
    {
        [, $batch] = $this->stocked(10);
        $this->actingAs($this->makeMember($this->shop, 'attendant'))->get(route('rush-care.counter.adjust', $batch->id))->assertForbidden();

        $this->actingAs($this->owner)->post(route('rush-care.counter.adjust.store', $batch->id), ['reason' => 'count_down', 'qty' => 11])->assertSessionHasErrors('qty');
        $this->post(route('rush-care.counter.adjust.store', $batch->id), ['reason' => 'other', 'qty' => 1])->assertSessionHasErrors('note');
        $this->post(route('rush-care.counter.adjust.store', $batch->id), ['reason' => 'count_up', 'qty' => 3])->assertRedirect(route('rush-care.counter.stock'));
        $this->post(route('rush-care.counter.adjust.store', $batch->id), ['reason' => 'expired_removal', 'qty' => 13])->assertRedirect();

        $this->context()->set($this->shop->id, 'owner');
        $this->assertSame(0, (int) StockMovement::query()->where('batch_id', $batch->id)->sum('qty_base_units'));
        $this->assertSame(['adjust', 'expire'], StockMovement::query()->where('batch_id', $batch->id)->where('kind', '!=', 'receive')->orderBy('occurred_at')->orderBy('id')->pluck('kind')->all());
        $this->assertSame(2, AuditLog::query()->where('action', 'stock.adjust')->count());
        $this->context()->clear();

        $this->get(route('rush-care.counter.audit'))->assertOk()->assertSee('Stock changed')->assertSee('Expired, removed from the shelf');
    }

    public function test_activity_is_owner_only_and_other_shops_customers_are_hidden(): void
    {
        $this->actingAs($this->makeMember($this->shop, 'pharmacist'))->get(route('rush-care.counter.audit'))->assertForbidden();

        $other = $this->makeShop(name: 'Other');
        $this->context()->set($other->id, 'owner');
        $theirs = Customer::query()->create(['id' => (string) Str::uuid7(), 'name' => 'Not yours']);
        $this->context()->clear();
        $this->actingAs($this->owner)->get(route('rush-care.counter.customer', $theirs->id))->assertNotFound();
        $this->post(route('rush-care.counter.customer.repay', $theirs->id), ['amount_ugx' => 1, 'method' => 'cash'])->assertNotFound();
    }

    public function test_cash_counts_and_repayments_are_append_only(): void
    {
        $this->actingAs($this->owner)->post(route('rush-care.counter.close.store'), ['counted_ugx' => 0])->assertRedirect();
        $this->context()->set($this->shop->id, 'owner');
        $count = ClosingCount::query()->firstOrFail();
        $this->expectException(LogicException::class);
        $count->update(['counted_ugx' => 5]);
    }

    public function test_repayment_rows_are_append_only(): void
    {
        $this->context()->set($this->shop->id, 'owner');
        $c = Customer::query()->create(['id' => (string) Str::uuid7(), 'name' => 'X']);
        $r = CreditRepayment::query()->create(['customer_id' => $c->id, 'amount_ugx' => 1, 'method' => 'cash', 'business_date' => $this->today(), 'occurred_at' => now()]);
        $this->expectException(LogicException::class);
        $r->delete();
    }

    public function test_today_page_shows_owner_control_panels(): void
    {
        $this->actingAs($this->owner)->get(route('rush-care.counter.owner'))->assertOk()
            ->assertSee('Cash count')->assertSee('Sales by attendant today')->assertSee('Phone for the evening summary');
        $this->post(route('rush-care.counter.summary-phone'), ['summary_phone' => '0772 000 111'])->assertRedirect();
        $this->assertSame('+256772000111', $this->shop->fresh()->summary_phone);
        $this->post(route('rush-care.counter.summary-phone'), ['summary_phone' => 'call me'])->assertSessionHasErrors('summary_phone');
    }
}
