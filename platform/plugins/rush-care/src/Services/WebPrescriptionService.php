<?php

namespace Botble\RushCare\Services;

use Botble\RushCare\Models\WebPrescription;
use Botble\RushCare\Models\WebPrescriptionAccess;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Website prescriptions: encrypted at rest, every touch logged, required at checkout for Rx items. */
class WebPrescriptionService
{
    private const DISK = 'local';

    public const SESSION_KEY = 'rc_web_prescriptions';

    public const RX_TAG_SLUG = 'prescription-required';

    /** @param  array{name: string, phone: string, area?: string|null, note?: string|null}  $data */
    public function store(UploadedFile $photo, array $data): WebPrescription
    {
        $ext = $photo->guessExtension() === 'png' ? 'png' : 'jpg';
        $id = (string) Str::uuid7();
        $path = 'rush-care/web-prescriptions/'.now()->format('Y/m')."/{$id}.{$ext}.enc";
        Storage::disk(self::DISK)->put($path, Crypt::encryptString((string) file_get_contents($photo->getRealPath())));

        return DB::transaction(function () use ($id, $path, $data): WebPrescription {
            $rx = WebPrescription::query()->create([
                'id' => $id, 'reference' => $this->newReference(), 'photo_path' => $path, 'consent_at' => now(),
                'name' => $data['name'], 'phone' => $data['phone'], 'area' => $data['area'] ?? null, 'note' => $data['note'] ?? null,
            ]);
            $this->log($rx, null, 'upload');

            return $rx;
        });
    }

    /** @return array{0: string, 1: string}|null decrypted bytes and mime type; logs the view */
    public function photo(WebPrescription $rx, int $userId): ?array
    {
        if (! Storage::disk(self::DISK)->exists($rx->photo_path)) {
            return null;
        }
        $this->log($rx, $userId, 'view');

        return [Crypt::decryptString((string) Storage::disk(self::DISK)->get($rx->photo_path)), str_contains($rx->photo_path, '.png.') ? 'image/png' : 'image/jpeg'];
    }

    public function review(WebPrescription $rx, string $status, int $userId, ?string $note): void
    {
        $rx->forceFill(['status' => $status, 'reviewed_by' => $userId, 'reviewed_at' => now(), 'review_note' => $note])->save();
        $this->log($rx, $userId, $status);
    }

    /** @param  list<string>  $ids  prescriptions this browser sent; attaches the unlinked ones to the order */
    public function linkToOrder(array $ids, int $orderId): int
    {
        $linked = 0;
        foreach (WebPrescription::query()->whereIn('id', $ids)->whereNull('ec_order_id')->get() as $rx) {
            $rx->forceFill(['ec_order_id' => $orderId])->save();
            $this->log($rx, null, 'linked');
            $linked++;
        }

        return $linked;
    }

    /**
     * Names of the cart items that need a prescription: the product, or the product a variation belongs to,
     * carries the pharmacist's "Prescription required" tag.
     *
     * @param  list<int>  $productIds
     * @return list<string>
     */
    public function prescriptionItems(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        $parents = DB::table('ec_product_variations')->whereIn('product_id', $productIds)->pluck('configurable_product_id', 'product_id')->all();
        $lookup = array_values(array_unique(array_merge($productIds, array_values($parents))));
        $tagged = DB::table('ec_product_tag_product as tp')->join('ec_product_tags as t', 't.id', '=', 'tp.tag_id')
            ->whereIn('tp.product_id', $lookup)->get(['tp.product_id', 't.name'])
            ->filter(fn ($r) => Str::slug((string) $r->name) === self::RX_TAG_SLUG)->pluck('product_id')->map(fn ($id) => (int) $id)->all();
        $needs = array_values(array_filter($productIds, fn (int $id) => in_array($id, $tagged, true) || in_array((int) ($parents[$id] ?? 0), $tagged, true)));

        return $needs === [] ? [] : DB::table('ec_products')->whereIn('id', $needs)->orderBy('name')->pluck('name')->map(fn ($n) => (string) $n)->all();
    }

    /** @return list<string> ids this browser session uploaded and that are still waiting for an order */
    public function pendingInSession(): array
    {
        $ids = array_values(array_filter((array) session(self::SESSION_KEY, []), 'is_string'));

        return $ids === [] ? [] : WebPrescription::query()->whereIn('id', $ids)->whereNull('ec_order_id')
            ->where('status', '!=', 'rejected')->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    private function log(WebPrescription $rx, ?int $userId, string $action): void
    {
        WebPrescriptionAccess::query()->create(['web_prescription_id' => $rx->id, 'user_id' => $userId, 'action' => $action, 'occurred_at' => now()]);
    }

    private function newReference(): string
    {
        do {
            // No 0/O or 1/I: read out over the phone.
            $ref = 'RX-'.substr(str_shuffle(str_repeat('23456789ABCDEFGHJKLMNPQRSTUVWXYZ', 3)), 0, 6);
        } while (WebPrescription::query()->where('reference', $ref)->exists());

        return $ref;
    }
}
