<?php

namespace Botble\RushCare\Http\Controllers\Counter;

use Botble\RushCare\Domain\BusinessDate;
use Botble\RushCare\Domain\CreditBook;
use Botble\RushCare\Models\Batch;
use Botble\RushCare\Models\Customer;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Models\Staff;
use Botble\RushCare\Services\OwnerControlService;
use Botble\RushCare\Services\PrivacyService;
use Botble\RushCare\Services\ShopReport;
use Botble\RushCare\Support\ShopContext;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Phase 3 owner control: stock adjustments, closing cash count, activity log and the credit book. */
class OwnerControlController extends Controller
{
    public function __construct(private ShopContext $context, private ShopReport $report, private OwnerControlService $control) {}

    private function shop(): Shop
    {
        return Shop::query()->findOrFail($this->context->requireShopId());
    }

    private function today(): string
    {
        return BusinessDate::of(now(), $this->report->shopTimezone());
    }

    /** @param  array<string, string|int>  $r */
    private function t(string $key, array $r = []): string
    {
        return trans('plugins/rush-care::counter.'.$key, $r);
    }

    /** @param  array<string, mixed>  $data */
    private function view(string $name, array $data): View
    {
        return view('plugins/rush-care::counter.'.$name, $data + ['canManageStock' => Gate::allows('rc.manage-stock'), 'shop' => $this->shop()]);
    }

    // ---------- stock adjustments ----------

    public function adjustForm(string $batch): View
    {
        abort_unless(Gate::allows('rc.adjust-stock'), 403);
        $b = Batch::query()->with('shopProduct.product')->findOrFail($batch);

        return $this->view('adjust', ['batch' => $b, 'onHand' => (int) $this->report->batchOnHand($b->id), 'reasons' => array_keys(OwnerControlService::REASONS)]);
    }

    public function adjust(Request $request, string $batch): RedirectResponse
    {
        abort_unless(Gate::allows('rc.adjust-stock'), 403);
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(OwnerControlService::REASONS))],
            'qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:200', 'required_if:reason,other'],
        ], [], ['qty' => $this->t('adjust.qty'), 'note' => $this->t('adjust.note')]);
        $b = Batch::query()->findOrFail($batch);
        try {
            $this->control->adjust($b->id, $data['reason'], (int) $data['qty'], $data['note'] ?? null, (int) $request->user()->getKey());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['qty' => $this->t('adjust.'.$e->getMessage())]);
        }

        return redirect()->route('rush-care.counter.stock')->with('status', $this->t('adjust.saved'));
    }

    // ---------- closing cash count ----------

    public function closeForm(): View
    {
        abort_unless(Gate::allows('rc.count-cash'), 403);
        $today = $this->today();

        return $this->view('close', ['expected' => $this->report->cashExpected($today), 'last' => $this->report->cashCount($today), 'byMethod' => $this->report->byMethod($today)]);
    }

    public function close(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('rc.count-cash'), 403);
        $data = $request->validate([
            'counted_ugx' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'note' => ['nullable', 'string', 'max:200'],
        ], [], ['counted_ugx' => $this->t('close.counted')]);
        $r = $this->control->countCash((int) $data['counted_ugx'], $data['note'] ?? null, (int) $request->user()->getKey());

        return redirect()->route('rush-care.counter.close')->with('rc_count', $r);
    }

    // ---------- activity ----------

    public function audit(Request $request): View
    {
        abort_unless(Gate::allows('rc.view-audit'), 403);
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d'], 'who' => ['nullable', 'string', 'max:64']]);
        $date = $data['date'] ?? $this->today();
        $people = Staff::query()->orderBy('name')->get(['id', 'name'])->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])
            ->concat(DB::table('rc_memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')->where('m.shop_id', $this->context->requireShopId())
                ->get(['u.id', 'u.first_name', 'u.last_name'])->map(fn ($u) => ['id' => (string) $u->id, 'name' => trim($u->first_name.' '.$u->last_name)]));

        return $this->view('audit', ['date' => $date, 'who' => $data['who'] ?? null, 'people' => $people, 'rows' => $this->report->activity($date, $data['who'] ?? null)]);
    }

    // ---------- credit book ----------

    public function credit(): View
    {
        abort_unless(Gate::allows('rc.take-repayment'), 403);

        return $this->view('credit', ['rows' => $this->report->creditList()]);
    }

    public function customer(string $customer): View
    {
        abort_unless(Gate::allows('rc.take-repayment'), 403);
        $c = Customer::query()->findOrFail($customer);
        $shopId = $this->context->requireShopId();
        $credits = DB::table('rc_sales as s')->where('s.shop_id', $shopId)->where('s.customer_id', $c->id)
            ->whereNotExists(fn ($q) => $q->from('rc_sale_voids as v')->whereColumn('v.sale_id', 's.id'))
            ->join('rc_payments as pm', 'pm.sale_id', '=', 's.id')->where('pm.method', 'credit')
            ->get(['s.id', 's.occurred_at', 'pm.amount_ugx'])->map(fn ($r) => (object) ['kind' => 'credit', 'at' => $r->occurred_at, 'amount' => (int) $r->amount_ugx, 'sale' => $r->id]);
        $repaid = DB::table('rc_credit_repayments')->where('shop_id', $shopId)->where('customer_id', $c->id)
            ->get(['occurred_at', 'amount_ugx', 'method'])->map(fn ($r) => (object) ['kind' => 'repaid', 'at' => $r->occurred_at, 'amount' => (int) $r->amount_ugx, 'method' => $r->method]);
        $balance = $this->report->creditBalance($c->id);

        return $this->view('customer', [
            'customer' => $c, 'balance' => $balance, 'entries' => $credits->concat($repaid)->sortByDesc('at')->values(),
            'canManage' => Gate::allows('rc.manage-credit'), 'canPrivacy' => Gate::allows('rc.manage-privacy'),
            'reminderBlock' => CreditBook::reminderBlock($c->consent_sms_at?->toIso8601String(), $c->phone, $balance),
        ]);
    }

    /** A copy of everything held about this customer, for them (DPPA right of access). */
    public function customerExport(Request $request, string $customer, PrivacyService $privacy): JsonResponse
    {
        abort_unless(Gate::allows('rc.manage-privacy'), 403);
        $c = Customer::query()->findOrFail($customer);
        $data = $privacy->export($c, (int) $request->user()?->getAuthIdentifier());

        return response()->json($data, 200, [
            'Content-Disposition' => 'attachment; filename="customer-'.substr($c->id, -6).'.json"', 'Cache-Control' => 'private, no-store',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function customerErase(Request $request, string $customer, PrivacyService $privacy): RedirectResponse
    {
        abort_unless(Gate::allows('rc.manage-privacy'), 403);
        $request->validate(['confirm' => ['required', 'accepted']]);
        $c = Customer::query()->findOrFail($customer);
        try {
            $privacy->erase($c, (int) $request->user()?->getAuthIdentifier());
        } catch (DomainException $e) {
            return back()->withErrors(['confirm' => trans('plugins/rush-care::counter.privacy.'.$e->getMessage())]);
        }

        return redirect()->route('rush-care.counter.credit')->with('status', trans('plugins/rush-care::counter.privacy.erased'));
    }

    public function repay(Request $request, string $customer): RedirectResponse
    {
        abort_unless(Gate::allows('rc.take-repayment'), 403);
        $data = $request->validate([
            'amount_ugx' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'method' => ['required', Rule::in(OwnerControlService::REPAY_METHODS)],
            'reference' => ['nullable', 'string', 'max:64', 'required_unless:method,cash'],
        ], [], ['amount_ugx' => $this->t('credit.amount'), 'reference' => $this->t('sell.reference')]);
        $c = Customer::query()->findOrFail($customer);
        try {
            $this->control->repay($c, (int) $data['amount_ugx'], $data['method'], $data['reference'] ?? null, (int) $request->user()->getKey());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['amount_ugx' => $this->t('credit.'.$e->getMessage())]);
        }

        return back()->with('status', $this->t('credit.repaid'));
    }

    public function consent(Request $request, string $customer): RedirectResponse
    {
        abort_unless(Gate::allows('rc.manage-credit'), 403);
        $data = $request->validate([
            'consent' => ['required', 'boolean'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9 +]{9,20}$/', 'required_if:consent,1'],
        ], [], ['phone' => $this->t('sell.customer_phone')]);
        $this->control->setConsent(Customer::query()->findOrFail($customer), (bool) $data['consent'], $data['phone'] ?? null, (int) $request->user()->getKey());

        return back()->with('status', $this->t($data['consent'] ? 'credit.consent_saved' : 'credit.consent_removed'));
    }

    public function remind(Request $request, string $customer): RedirectResponse
    {
        abort_unless(Gate::allows('rc.manage-credit'), 403);
        try {
            $this->control->remind(Customer::query()->findOrFail($customer), $this->shop()->name, (int) $request->user()->getKey());
        } catch (DomainException $e) {
            return back()->withErrors(['remind' => $this->t('credit.block_'.$e->getMessage())]);
        }

        return back()->with('status', $this->t('credit.reminded'));
    }

    // ---------- evening summary phone ----------

    public function summaryPhone(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('rc.view-owner'), 403);
        $data = $request->validate(['summary_phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9 +]{9,20}$/']], [], ['summary_phone' => $this->t('owner_extra.phone')]);
        $phone = filled($data['summary_phone'] ?? null) ? CreditBook::phone($data['summary_phone']) : null;
        $this->shop()->forceFill(['summary_phone' => $phone])->save();

        return back()->with('status', $this->t('owner_extra.phone_saved'));
    }
}
