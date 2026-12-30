<?php

namespace Botble\RushCare\Http\Controllers;

use Botble\Ecommerce\Models\Order;
use Botble\RushCare\Services\RefillReminderService;
use Botble\RushCare\Services\StorefrontStock;
use Botble\Theme\Facades\Theme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

class RefillReminderController extends Controller
{
    public function __construct(private RefillReminderService $reminders) {}

    /** Signed URL from the thank-you page (see RushCareServiceProvider); a tampered order id fails the signature. */
    public function store(Request $request, Order $order): RedirectResponse
    {
        abort_if(StorefrontStock::shopId() === null, 404);
        $data = $request->validate([
            'days' => ['required', 'integer', Rule::in(RefillReminderService::DAYS)],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ()-]{9,20}$/'],
            'consent' => ['accepted'],
        ]);

        $reminder = $this->reminders->create($order, $data['phone'], (int) $data['days']);

        return back()->with('rc_refill_ok', trans('plugins/rush-care::storefront.refill.saved', ['date' => $reminder->remind_on->format('j M Y')]));
    }

    public function stopPage(string $token): mixed
    {
        return Theme::scope('rush-care.refill-stop', ['done' => null], 'plugins/rush-care::public.refill-stop')->render();
    }

    public function stop(string $token): mixed
    {
        $done = $this->reminders->stop($token) ? 'stopped' : 'already_stopped';

        return Theme::scope('rush-care.refill-stop', ['done' => $done], 'plugins/rush-care::public.refill-stop')->render();
    }
}
