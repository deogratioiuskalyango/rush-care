<?php

namespace Botble\RushCare\Http\Controllers\Admin;

use Botble\Base\Http\Controllers\BaseController;
use Botble\RushCare\Domain\Billing;
use Botble\RushCare\Domain\BusinessDate;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Services\BillingService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Rush Care's own console: every shop's sync health, last evening summary and subscription.
 * Cross-shop by design, so it reads raw tables grouped by shop (one query each, no per-shop loop).
 */
class ShopsController extends BaseController
{
    public function index(): View
    {
        $this->pageTitle(__('Shops'));
        $week = now()->subDays(7);

        $devices = DB::table('rc_devices')->whereNotNull('paired_at')->whereNull('revoked_at')
            ->groupBy('shop_id')->selectRaw('shop_id, count(*) as n, max(last_seen_at) as last_seen')->get()->keyBy('shop_id');
        $flagged = DB::table('rc_sales')->where('occurred_at', '>=', $week)->whereNotNull('flags')->whereRaw('json_length(flags) > 0')
            ->groupBy('shop_id')->selectRaw('shop_id, count(*) as n')->pluck('n', 'shop_id');
        $sales = DB::table('rc_sales')->where('occurred_at', '>=', $week)->groupBy('shop_id')->selectRaw('shop_id, count(*) as n')->pluck('n', 'shop_id');
        $summaries = DB::table('rc_daily_summaries')->whereNotNull('sent_at')->groupBy('shop_id')->selectRaw('shop_id, max(sent_at) as sent')->pluck('sent', 'shop_id');
        $subs = DB::table('rc_subscriptions')->pluck('paid_until', 'shop_id');
        $grace = BillingService::prices()['grace_days'];

        $rows = Shop::query()->orderBy('name')->get()->map(function (Shop $shop) use ($devices, $flagged, $sales, $summaries, $subs, $grace): array {
            $paid = isset($subs[$shop->id]) ? substr((string) $subs[$shop->id], 0, 10) : null;
            $today = BusinessDate::of(now(), $shop->timezone ?: 'Africa/Kampala');
            $d = $devices[$shop->id] ?? null;

            return [
                'shop' => $shop,
                'devices' => (int) ($d->n ?? 0),
                'last_seen' => $d?->last_seen,
                'sales_7d' => (int) ($sales[$shop->id] ?? 0),
                'flagged_7d' => (int) ($flagged[$shop->id] ?? 0),
                'summary_sent' => $summaries[$shop->id] ?? null,
                'paid_until' => $paid,
                'billing' => $paid ? Billing::state($paid, $today, $grace) : 'none',
                'setup_done' => $shop->getAttribute('setup_done_at') !== null,
            ];
        });

        return view('plugins/rush-care::admin.shops.index', ['rows' => $rows, 'prices' => BillingService::prices()]);
    }

    /** Record money Rush Care received outside the app (bank, MoMo to the company line, cash for setup). */
    public function recordPayment(Request $request, BillingService $billing): RedirectResponse
    {
        $data = $request->validate([
            'shop_id' => ['required', 'uuid', 'exists:rc_shops,id'],
            'kind' => ['required', Rule::in(['monthly', 'setup'])],
            'months' => ['required_if:kind,monthly', 'nullable', 'integer', 'min:1', 'max:24'],
            'amount_ugx' => ['required', 'integer', 'min:1', 'max:100000000'],
            'note' => ['required', 'string', 'max:200'],
        ], [], ['amount_ugx' => __('amount'), 'note' => __('reference')]);

        $shop = Shop::query()->findOrFail($data['shop_id']);
        try {
            $billing->recordManual($shop, $data['kind'], (int) ($data['months'] ?? 0), (int) $data['amount_ugx'], (int) $request->user()?->getAuthIdentifier(), $data['note']);
        } catch (UniqueConstraintViolationException) {
            return back()->with('rc_err', __('This reference is already recorded for :shop. Nothing was added.', ['shop' => $shop->name]));
        }

        return back()->with('rc_ok', __('Payment recorded for :shop.', ['shop' => $shop->name]));
    }
}
