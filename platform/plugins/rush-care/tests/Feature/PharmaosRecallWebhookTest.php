<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\RushCare\Contracts\MessagingProvider;
use Botble\RushCare\Http\Controllers\Api\PharmaosRecallController;
use Botble\RushCare\Models\AuditLog;
use Botble\RushCare\Models\Batch;
use Botble\RushCare\Models\Product;
use Botble\RushCare\Models\Recall;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Models\ShopProduct;
use Botble\RushCare\Models\StockMovement;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class PharmaosRecallWebhookTest extends FeatureTestCase
{
    private const SECRET = 'test-webhook-secret';

    private Product $product;

    private Batch $hit;

    private Batch $miss;

    protected function setUp(): void
    {
        parent::setUp();
        config(['plugins.rush-care.rush-care.pharmaos.webhook_secret' => self::SECRET]);
        $this->app->instance(MessagingProvider::class, new class implements MessagingProvider
        {
            public function send(string $phone, string $text): void {}
        });

        $this->product = Product::query()->create(['name' => 'Webhook test '.Str::random(4), 'drug_class' => 'C', 'nda_reg_no' => 'NDA/TEST/'.Str::random(6), 'reviewed_at' => now()]);
        $shop = $this->makeShop(Shop::DRUG_SHOP, 'Webhook shop');
        $this->context()->set($shop->id, 'owner');
        $item = ShopProduct::query()->create(['product_id' => $this->product->id, 'price_per_base_unit_ugx' => 200]);
        $this->hit = Batch::query()->create(['shop_product_id' => $item->id, 'batch_no' => 'WB-1', 'expiry_date' => now()->addYear()->toDateString(), 'unit_cost_ugx' => 100]);
        $this->miss = Batch::query()->create(['shop_product_id' => $item->id, 'batch_no' => 'WB-2', 'expiry_date' => now()->addYear()->toDateString(), 'unit_cost_ugx' => 100]);
        StockMovement::query()->create(['batch_id' => $this->hit->id, 'qty_base_units' => 10, 'kind' => 'receive', 'occurred_at' => now()]);
        $this->context()->clear();
    }

    /** @param  array<string, mixed>  $overrides */
    private function send(array $overrides = [], ?string $secret = self::SECRET, ?int $at = null): TestResponse
    {
        $body = json_encode($overrides + [
            'event' => 'recall.opened', 'recall_id' => 'po-rec-'.$this->product->id, 'nda_reg_no' => strtolower($this->product->nda_reg_no),
            'batch_nos' => ['wb-1'], 'source_url' => 'https://www.nda.or.ug/recall-test', 'issued_on' => now()->toDateString(),
        ], JSON_THROW_ON_ERROR);
        $ts = (string) ($at ?? time());

        return $this->call('POST', route('rush-care.api.pharmaos.recalls'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_PHARMAOS_TIMESTAMP' => $ts,
            'HTTP_X_PHARMAOS_SIGNATURE' => 'sha256='.hash_hmac('sha256', $ts.'.'.$body, (string) $secret),
        ], $body);
    }

    private function blockedReason(Batch $batch): ?string
    {
        return Batch::withoutGlobalScopes()->whereKey($batch->id)->value('blocked_reason');
    }

    public function test_signed_recall_blocks_the_batch_once(): void
    {
        $this->send()->assertCreated()->assertJson(['status' => 'blocked', 'batches_blocked' => 1]);
        $this->assertSame('recalled', $this->blockedReason($this->hit));
        $this->assertNull($this->blockedReason($this->miss));

        $recall = Recall::query()->where('pharmaos_ref', 'po-rec-'.$this->product->id)->firstOrFail();
        $this->assertNull($recall->entered_by);
        $this->assertTrue(AuditLog::withoutGlobalScopes()->where('subject_id', $recall->id)->where('actor_id', 'pharmaos')->exists());

        $this->send()->assertOk()->assertJson(['status' => 'duplicate']);
        $this->assertSame(1, Recall::query()->where('pharmaos_ref', 'po-rec-'.$this->product->id)->count());
    }

    public function test_bad_signature_old_timestamp_and_disabled_secret_are_refused(): void
    {
        $this->send(secret: 'wrong')->assertStatus(401);
        $this->send(at: time() - PharmaosRecallController::MAX_SKEW_SECONDS - 5)->assertStatus(401);
        config(['plugins.rush-care.rush-care.pharmaos.webhook_secret' => '']);
        $this->send()->assertStatus(503);
        $this->assertNull($this->blockedReason($this->hit));
    }

    public function test_bad_payload_and_unknown_product(): void
    {
        $this->send(['batch_nos' => []])->assertStatus(422);
        $this->send(['source_url' => 'http://insecure.example'])->assertStatus(422);
        $this->send(['nda_reg_no' => 'NDA/NOT/LISTED'])->assertOk()->assertJson(['status' => 'no_product']);
        $this->assertNull($this->blockedReason($this->hit));
    }
}
