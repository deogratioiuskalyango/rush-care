<?php

namespace Botble\RushCare\Services;

use Botble\RushCare\Contracts\MessagingProvider;
use Botble\RushCare\Domain\BusinessDate;
use Botble\RushCare\Domain\EveningSummary;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Support\ShopContext;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends each shop its evening summary once, after closing time. The (shop_id, business_date) unique
 * row is claimed before sending, so two schedulers or a retry can never send twice.
 */
class EveningSummaryService
{
    public function __construct(private ShopContext $context, private ShopReport $report, private MessagingProvider $messages) {}

    /** @return list<string> ids of shops whose closing time has passed today and that have no summary yet */
    public function dueShops(DateTimeImmutable $now): array
    {
        $this->context->system();
        $due = [];
        foreach (Shop::query()->get(['id', 'closing_time', 'timezone']) as $shop) {
            $tz = new DateTimeZone($shop->timezone ?: 'Africa/Kampala');
            $local = $now->setTimezone($tz);
            $date = $local->format('Y-m-d');
            if ($local->format('H:i:s') >= (string) $shop->closing_time
                && ! DB::table('rc_daily_summaries')->where('shop_id', $shop->id)->where('business_date', $date)->exists()) {
                $due[] = $shop->id;
            }
        }
        $this->context->clear();

        return $due;
    }

    /** @return array<string, mixed> the payload, for previews and tests */
    public function build(string $shopId, string $date): array
    {
        $this->context->set($shopId, 'system');
        try {
            $shop = Shop::query()->findOrFail($shopId);

            return EveningSummary::build($this->report->summaryInput($date, $shop->name));
        } finally {
            $this->context->clear();
        }
    }

    /** @return string sent | already_sent | no_phone | failed */
    public function send(string $shopId, ?string $date = null): string
    {
        $shop = $this->shopFor($shopId);
        $date ??= BusinessDate::of(now(), $shop->timezone ?: 'Africa/Kampala');
        $payload = $this->build($shopId, $date);

        $claimed = DB::table('rc_daily_summaries')->insertOrIgnore([
            'id' => (string) Str::uuid7(), 'shop_id' => $shopId, 'business_date' => $date,
            'payload' => json_encode($payload), 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($claimed === 0) {
            return 'already_sent';
        }

        $row = DB::table('rc_daily_summaries')->where('shop_id', $shopId)->where('business_date', $date);
        if (blank($shop->summary_phone)) {
            $row->update(['channel' => 'none', 'updated_at' => now()]);

            return 'no_phone';
        }

        $t = fn (string $key, array $r) => trans('plugins/rush-care::counter.summary.'.$key, $r);
        // WhatsApp first (the provider uses the approved template), then a 2-segment SMS.
        foreach (['whatsapp' => EveningSummary::text($payload, $t), 'sms' => EveningSummary::sms($payload, $t)] as $channel => $text) {
            try {
                $this->messages->send((string) $shop->summary_phone, $text);
                $row->update(['channel' => $channel, 'sent_at' => now(), 'error' => null, 'updated_at' => now()]);

                return 'sent';
            } catch (Throwable $e) {
                report($e);
                $row->update(['error' => Str::limit($channel.': '.$e->getMessage(), 190), 'updated_at' => now()]);
            }
        }

        return 'failed';
    }

    private function shopFor(string $shopId): Shop
    {
        $this->context->set($shopId, 'system');
        try {
            return Shop::query()->findOrFail($shopId);
        } finally {
            $this->context->clear();
        }
    }
}
