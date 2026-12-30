<?php

namespace Botble\RushCare\Http\Controllers\Admin;

use Botble\Base\Http\Controllers\BaseController;
use Botble\RushCare\Models\Rider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RiderController extends BaseController
{
    public function index()
    {
        $this->pageTitle(trans('plugins/rush-care::delivery.riders'));

        $riders = Rider::query()->withCount(['deliveries as open_count' => fn ($q) => $q->whereIn('status', ['packed', 'out_for_delivery'])])
            ->orderByDesc('active')->orderBy('name')->get();

        return view('plugins/rush-care::admin.riders.index', compact('riders'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:32', 'regex:/^\+?[0-9 ]{9,16}$/'],
        ]);

        $rider = Rider::query()->create($data + ['active' => true]);

        return back()->with('rc_link', [$rider->name, route('rush-care.rider.index', $rider->issueToken())]);
    }

    /** New private link; the old one stops working. */
    public function link(Rider $rider): RedirectResponse
    {
        return back()->with('rc_link', [$rider->name, route('rush-care.rider.index', $rider->issueToken())]);
    }

    public function toggle(Rider $rider): RedirectResponse
    {
        $rider->forceFill(['active' => ! $rider->active])->save();

        return back()->with('rc_ok', $rider->active ? trans('plugins/rush-care::delivery.can_take_deliveries_again', ['name' => $rider->name]) : trans('plugins/rush-care::delivery.is_switched_off_their_link_stops_working', ['name' => $rider->name]));
    }
}
