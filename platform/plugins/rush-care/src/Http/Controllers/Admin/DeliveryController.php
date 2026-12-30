<?php

namespace Botble\RushCare\Http\Controllers\Admin;

use Botble\Base\Http\Controllers\BaseController;
use Botble\Ecommerce\Models\Order;
use Botble\RushCare\Models\Delivery;
use Botble\RushCare\Models\Rider;
use Botble\RushCare\Services\DeliveryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class DeliveryController extends BaseController
{
    public function __construct(private DeliveryService $deliveries) {}

    public function index(Request $request)
    {
        $this->pageTitle(trans('plugins/rush-care::delivery.deliveries'));

        $status = $request->query('status');
        $statuses = ['pending', 'packed', 'out_for_delivery', 'failed', 'delivered', 'cancelled'];

        $list = Delivery::query()
            ->with(['order:id,code,created_at', 'rider:id,name', 'zone:id,name'])
            ->when(in_array($status, $statuses, true), fn ($q) => $q->where('status', $status))
            ->orderByRaw("FIELD(status, 'failed', 'pending', 'packed', 'out_for_delivery', 'delivered', 'cancelled')")
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $counts = Delivery::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $missing = Order::query()->where('is_finished', 1)->whereNotIn('id', Delivery::query()->select('order_id'))->count();

        return view('plugins/rush-care::admin.deliveries.index', compact('list', 'counts', 'statuses', 'status', 'missing'));
    }

    public function show(Delivery $delivery)
    {
        $this->pageTitle(trans('plugins/rush-care::delivery.delivery_for_order', ['code' => $delivery->order?->code]));

        $delivery->load(['order.products', 'rider', 'zone', 'events']);
        $riders = Rider::query()->where('active', true)->orderBy('name')->get();

        return view('plugins/rush-care::admin.deliveries.show', compact('delivery', 'riders'));
    }

    public function assign(Request $request, Delivery $delivery): RedirectResponse
    {
        $data = $request->validate(['rider_id' => ['required', 'uuid', Rule::exists('rc_riders', 'id')->where('active', true)]]);

        return $this->attempt(fn () => $this->deliveries->assign($delivery, Rider::query()->findOrFail($data['rider_id']), 'admin', (string) auth()->id()), trans('plugins/rush-care::delivery.rider_assigned'));
    }

    public function status(Request $request, Delivery $delivery): RedirectResponse
    {
        $data = $request->validate([
            'to' => ['required', Rule::in(['packed', 'out_for_delivery', 'failed', 'cancelled'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->attempt(fn () => $this->deliveries->move($delivery, $data['to'], 'admin', (string) auth()->id(), $data['note'] ?? null), trans('plugins/rush-care::delivery.delivery_updated'));
    }

    public function markDelivered(Request $request, Delivery $delivery): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);

        return $this->attempt(fn () => $this->deliveries->adminMarkDelivered($delivery, $data['reason'], (string) auth()->id()), trans('plugins/rush-care::delivery.marked_delivered'));
    }

    /** Creates deliveries for finished orders placed before this system existed. */
    public function sync(): RedirectResponse
    {
        $made = 0;
        Order::query()->where('is_finished', 1)->whereNotIn('id', Delivery::query()->select('order_id'))
            ->orderBy('id')->limit(200)->get()
            ->each(function (Order $order) use (&$made): void {
                $this->deliveries->createForOrder($order);
                $made++;
            });

        return back()->with('rc_ok', trans_choice(':count delivery created.|:count deliveries created.', $made, ['count' => $made]));
    }

    private function attempt(callable $action, string $ok): RedirectResponse
    {
        try {
            $action();
        } catch (InvalidArgumentException $e) {
            return back()->with('rc_err', $e->getMessage());
        }

        return back()->with('rc_ok', $ok);
    }
}
