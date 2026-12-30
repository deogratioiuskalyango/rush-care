<?php

namespace Botble\RushCare\Http\Controllers;

use Botble\Base\Http\Controllers\BaseController;
use Botble\RushCare\Domain\DeliveryFlow;
use Botble\RushCare\Models\Delivery;
use Botble\RushCare\Models\Rider;
use Botble\RushCare\Services\DeliveryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * The rider's phone page. Access is a private link (token) per rider; a rider sees
 * and changes only deliveries assigned to them. Switching a rider off kills the link.
 */
class RiderAppController extends BaseController
{
    public function __construct(private DeliveryService $deliveries) {}

    public function index(string $token)
    {
        $rider = $this->rider($token);

        $open = $rider->deliveries()->with('order:id,code')
            ->whereIn('status', ['packed', 'out_for_delivery', 'pending'])
            ->orderByRaw("FIELD(status, 'out_for_delivery', 'packed', 'pending')")->oldest()->get();
        $done = $rider->deliveries()->with('order:id,code')
            ->whereIn('status', ['delivered', 'failed'])->where('updated_at', '>=', now()->startOfDay())
            ->latest('updated_at')->get();

        return response()
            ->view('plugins/rush-care::rider.index', compact('rider', 'token', 'open', 'done'))
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function start(string $token, string $delivery): RedirectResponse
    {
        $rider = $this->rider($token);

        return $this->attempt($token, fn () => $this->deliveries->move($this->own($rider, $delivery), 'out_for_delivery', 'rider', $rider->getKey()), trans('plugins/rush-care::delivery.started_the_customer_got_a_code_by_sms'));
    }

    public function delivered(Request $request, string $token, string $delivery): RedirectResponse
    {
        $rider = $this->rider($token);
        $code = $request->validate(['code' => ['required', 'digits:4']])['code'];
        $item = $this->own($rider, $delivery);

        try {
            $ok = $this->deliveries->confirmDelivered($item, $code, $rider);
        } catch (InvalidArgumentException $e) {
            return $this->back($token)->with('rc_err', $e->getMessage());
        }

        if ($ok) {
            return $this->back($token)->with('rc_ok', trans('plugins/rush-care::delivery.delivered_thank_you'));
        }

        $left = max(0, DeliveryFlow::MAX_OTP_TRIES - $item->refresh()->otp_tries);

        return $this->back($token)->with('rc_err', $left > 0
            ? trans_choice('Wrong code. :count try left.|Wrong code. :count tries left.', $left, ['count' => $left])
            : trans('plugins/rush-care::delivery.wrong_code_too_many_times_call_the_pharmacy'));
    }

    public function failed(Request $request, string $token, string $delivery): RedirectResponse
    {
        $rider = $this->rider($token);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:200']])['reason'];

        return $this->attempt($token, fn () => $this->deliveries->move($this->own($rider, $delivery), 'failed', 'rider', $rider->getKey(), $reason), trans('plugins/rush-care::delivery.saved_the_pharmacy_will_call_the_customer'));
    }

    private function rider(string $token): Rider
    {
        return Rider::findByToken($token) ?? abort(404);
    }

    /** 404 (not 403) for someone else's delivery, so the link can't be used to probe ids. */
    private function own(Rider $rider, string $id): Delivery
    {
        return $rider->deliveries()->whereKey($id)->first() ?? abort(404);
    }

    private function attempt(string $token, callable $action, string $ok): RedirectResponse
    {
        try {
            $action();
        } catch (InvalidArgumentException $e) {
            return $this->back($token)->with('rc_err', $e->getMessage());
        }

        return $this->back($token)->with('rc_ok', $ok);
    }

    private function back(string $token): RedirectResponse
    {
        return redirect()->route('rush-care.rider.index', $token);
    }
}
