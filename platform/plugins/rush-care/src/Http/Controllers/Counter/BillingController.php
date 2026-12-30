<?php

namespace Botble\RushCare\Http\Controllers\Counter;

use Botble\RushCare\Domain\CreditBook;
use Botble\RushCare\Models\Invoice;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Services\BillingService;
use Botble\RushCare\Support\ShopContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Throwable;

class BillingController extends Controller
{
    public function __construct(private readonly ShopContext $context, private readonly BillingService $billing) {}

    private function shop(): Shop
    {
        return Shop::query()->findOrFail($this->context->requireShopId());
    }

    public function index(): View
    {
        abort_unless(Gate::allows('rc.manage-billing'), 403);
        $shop = $this->shop();

        return view('plugins/rush-care::counter.billing', [
            'shop' => $shop, 'canManageStock' => Gate::allows('rc.manage-stock'),
            'status' => $this->billing->status($shop), 'prices' => BillingService::prices(),
            'invoices' => Invoice::query()->latest()->limit(24)->get(),
            'manual' => config('plugins.rush-care.rush-care.payments') !== 'pesapal',
            'manualText' => config('plugins.rush-care.rush-care.billing.manual_instructions'),
            'referralLink' => $shop->getAttribute('referral_code') ? route('rush-care.signup', ['ref' => $shop->getAttribute('referral_code')]) : null,
        ]);
    }

    public function pay(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('rc.manage-billing'), 403);
        $data = $request->validate([
            'months' => ['required', 'integer', Rule::in([1, 3, 6, 12])],
            'phone' => ['required', 'string', 'regex:/^(\+?256|0)7\d{8}$/'],
        ], [], ['phone' => trans('plugins/rush-care::counter.billing.phone')]);

        try {
            [, $redirect] = $this->billing->startPayment($this->shop(), (int) $data['months'], CreditBook::phone(preg_replace('/\s+/', '', $data['phone'])), (int) $request->user()?->getAuthIdentifier());
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['phone' => trans('plugins/rush-care::counter.billing.provider_down')]);
        }

        // Pesapal hosts the payment page; leaving our domain is the point.
        return $redirect !== null ? redirect()->away($redirect) : redirect()->route('rush-care.counter.billing')->with('status', trans('plugins/rush-care::counter.billing.requested'));
    }

    /** The payer comes back from Pesapal. */
    public function back(Request $request): RedirectResponse
    {
        $ref = (string) $request->query('OrderTrackingId', '');
        $invoice = $ref !== '' ? Invoice::query()->where('provider_ref', $ref)->first() : null;
        $state = $invoice ? $this->billing->check($invoice) : 'pending';

        return redirect()->route('rush-care.counter.billing')->with('status', trans('plugins/rush-care::counter.billing.result_'.$state));
    }

    /** Pesapal's server-to-server notice (IPN). No session: the invoice is found by tracking id, and we ask Pesapal for the truth. */
    public function ipn(Request $request): JsonResponse
    {
        $ref = (string) $request->input('OrderTrackingId', '');
        // No shop session here. The tracking id (random, issued by Pesapal to us) is what names the shop,
        // like a pairing code; and check() asks Pesapal itself, so a forged call can't mark anything paid.
        $invoice = $ref !== '' ? Invoice::query()->withoutGlobalScopes()->where('provider_ref', $ref)->first() : null;
        if ($invoice) {
            $this->billing->check($invoice);
        }

        return response()->json([
            'orderNotificationType' => (string) $request->input('OrderNotificationType', 'IPNCHANGE'),
            'orderTrackingId' => $ref, 'orderMerchantReference' => (string) $request->input('OrderMerchantReference', ''),
            'status' => $invoice ? 200 : 500,
        ]);
    }
}
