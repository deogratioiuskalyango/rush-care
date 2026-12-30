<?php

namespace Botble\RushCare\Http\Controllers\Counter;

use Botble\RushCare\Models\Device;
use Botble\RushCare\Models\Staff;
use Botble\RushCare\Services\DeviceService;
use Botble\RushCare\Services\StaffService;
use Botble\RushCare\Services\StockService;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Staff with PINs and the phones paired to this shop. Owner and admin only. */
class TeamController extends Controller
{
    public function __construct(private StockService $stock, private StaffService $staff, private DeviceService $devices) {}

    public function index(): View
    {
        abort_unless(Gate::allows('rc.manage-staff'), 403);

        return view('plugins/rush-care::counter.team', [
            'shop' => $this->stock->shop(), 'canManageStock' => true,
            'staff' => Staff::query()->orderByDesc('active')->orderBy('name')->get(),
            'devices' => Device::query()->whereNull('revoked_at')->orderByDesc('created_at')->get(),
            'pairUrl' => route('rush-care.counter.device'),
        ]);
    }

    public function storeStaff(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('rc.manage-staff'), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'role' => ['required', Rule::in(StaffService::ROLES)],
            'pin' => ['required', 'string'],
            'discount_limit_ugx' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ], [], trans('plugins/rush-care::counter.team.fields'));

        try {
            $this->staff->create($data['name'], $data['role'], $data['pin'], (int) ($data['discount_limit_ugx'] ?? 0), (int) auth()->id());
        } catch (DomainException $e) {
            return back()->withInput($request->except('pin'))->withErrors(['pin' => trans('plugins/rush-care::counter.team.pin_'.$e->getMessage())]);
        }

        return back()->with('status', trans('plugins/rush-care::counter.team.staff_added', ['name' => $data['name']]));
    }

    public function updateStaff(Request $request, string $staff): RedirectResponse
    {
        abort_unless(Gate::allows('rc.manage-staff'), 403);
        $model = Staff::query()->findOrFail($staff);
        $data = $request->validate([
            'role' => ['required', Rule::in(StaffService::ROLES)],
            'pin' => ['nullable', 'string'],
            'discount_limit_ugx' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'active' => ['nullable', 'boolean'],
        ], [], trans('plugins/rush-care::counter.team.fields'));

        try {
            $this->staff->update($model, $data['role'], (int) ($data['discount_limit_ugx'] ?? 0), $request->boolean('active'), filled($data['pin'] ?? null) ? (string) $data['pin'] : null, (int) auth()->id());
        } catch (DomainException $e) {
            return back()->withErrors(['pin_'.$model->id => trans('plugins/rush-care::counter.team.pin_'.$e->getMessage())]);
        }

        return back()->with('status', trans('plugins/rush-care::counter.team.staff_saved', ['name' => $model->name]));
    }

    public function pairDevice(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('rc.manage-staff'), 403);
        $data = $request->validate(['label' => ['required', 'string', 'min:2', 'max:60']], [], trans('plugins/rush-care::counter.team.fields'));
        [, $code] = $this->devices->startPairing($data['label'], (int) auth()->id());

        // The code is shown once, on the next page load only.
        return back()->with('rc_pair_code', $code)->with('rc_pair_label', $data['label']);
    }

    public function revokeDevice(string $device): RedirectResponse
    {
        abort_unless(Gate::allows('rc.manage-staff'), 403);
        $model = Device::query()->findOrFail($device);
        $this->devices->revoke($model, (int) auth()->id());

        return back()->with('status', trans('plugins/rush-care::counter.team.revoked', ['label' => $model->label]));
    }
}
