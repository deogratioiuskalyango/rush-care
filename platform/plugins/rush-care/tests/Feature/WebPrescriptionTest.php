<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\RushCare\Listeners\RequirePrescriptionAtCheckout;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Models\WebPrescription;
use Botble\RushCare\Models\WebPrescriptionAccess;
use Botble\RushCare\Services\WebPrescriptionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use LogicException;

class WebPrescriptionTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function upload(array $overrides = []): TestResponse
    {
        return $this->post(route('rush-care.prescription.store'), $overrides + [
            'photo' => UploadedFile::fake()->image('rx.jpg', 800, 600),
            'name' => 'Test Patient', 'phone' => '0772 123 456', 'area' => 'Ntinda', 'consent' => '1',
        ]);
    }

    /** A product carrying the pharmacist's "Prescription required" tag. */
    private function rxProduct(): int
    {
        $tagId = DB::table('ec_product_tags')->where('name', 'Prescription required')->value('id')
            ?? DB::table('ec_product_tags')->insertGetId(['name' => 'Prescription required', 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
        $productId = DB::table('ec_products')->insertGetId(['name' => 'Test Rx item', 'price' => 1000, 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ec_product_tag_product')->insert(['product_id' => $productId, 'tag_id' => $tagId]);

        return $productId;
    }

    public function test_upload_is_encrypted_logged_and_remembered_for_checkout(): void
    {
        $this->upload()->assertRedirect(route('public.rushcare.prescription'))->assertSessionHas('rc_rx_reference');

        $rx = WebPrescription::query()->latest()->firstOrFail();
        $this->assertMatchesRegularExpression('/^RX-[2-9A-HJ-NP-Z]{6}$/', $rx->reference);
        $raw = DB::table('rc_web_prescriptions')->where('id', $rx->id)->first();
        $this->assertStringNotContainsString('Test Patient', (string) $raw->name, 'name is encrypted in the table');
        $this->assertStringNotContainsString('JFIF', (string) Storage::disk('local')->get($rx->photo_path), 'photo is encrypted on disk');
        $this->assertSame(['upload'], WebPrescriptionAccess::query()->where('web_prescription_id', $rx->id)->pluck('action')->all());
        $this->assertSame([$rx->id], session(WebPrescriptionService::SESSION_KEY));
    }

    public function test_upload_needs_consent_and_an_image(): void
    {
        $this->upload(['consent' => null])->assertSessionHasErrors('consent');
        $this->upload(['photo' => UploadedFile::fake()->create('rx.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photo');
        $this->assertSame(0, WebPrescription::query()->where('area', 'Ntinda')->count());
    }

    public function test_checkout_refuses_rx_items_until_a_prescription_is_sent(): void
    {
        $productId = $this->rxProduct();
        $check = app(RequirePrescriptionAtCheckout::class);

        try {
            $check->handle(collect([(object) ['id' => $productId]]));
            $this->fail('Rx item checked out without a prescription');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Test Rx item', $e->getMessage());
        }

        $this->upload();
        $check->handle(collect([(object) ['id' => $productId]]));   // no exception now
        $this->assertTrue(true);
    }

    public function test_items_without_the_tag_check_out_freely(): void
    {
        $plain = DB::table('ec_products')->insertGetId(['name' => 'Plain item', 'price' => 500, 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
        app(RequirePrescriptionAtCheckout::class)->handle(collect([(object) ['id' => $plain]]));
        $this->assertSame([], app(WebPrescriptionService::class)->prescriptionItems([$plain]));
    }

    public function test_pharmacist_views_and_reviews_and_every_touch_is_logged(): void
    {
        $this->upload();
        $rx = WebPrescription::query()->latest()->firstOrFail();
        $admin = $this->makeMember($this->makeShop(Shop::DRUG_SHOP, 'Admin home'), 'owner');
        $admin->forceFill(['super_user' => 1])->save();

        $this->actingAs($admin)->get(route('rush-care.prescriptions.index'))->assertOk()->assertSee($rx->reference)->assertSee('Test Patient');
        $this->actingAs($admin)->get(route('rush-care.prescriptions.photo', $rx->id))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($admin)->post(route('rush-care.prescriptions.review', $rx->id), ['status' => 'rejected'])->assertSessionHasErrors('review_note');
        $this->actingAs($admin)->post(route('rush-care.prescriptions.review', $rx->id), ['status' => 'checked'])->assertRedirect();

        $this->assertSame('checked', $rx->refresh()->status);
        $this->assertSame(['upload', 'view', 'checked'], WebPrescriptionAccess::query()->where('web_prescription_id', $rx->id)->orderBy('occurred_at')->orderBy('id')->pluck('action')->all());
        $this->expectException(LogicException::class);
        WebPrescriptionAccess::query()->where('web_prescription_id', $rx->id)->firstOrFail()->delete();
    }

    public function test_customers_cannot_open_the_admin_list_or_photos(): void
    {
        $this->upload();
        $rx = WebPrescription::query()->latest()->firstOrFail();
        $this->get(route('rush-care.prescriptions.index'))->assertRedirect();
        $this->get(route('rush-care.prescriptions.photo', $rx->id))->assertRedirect();
        $this->assertSame(1, WebPrescriptionAccess::query()->where('web_prescription_id', $rx->id)->count());
    }
}
