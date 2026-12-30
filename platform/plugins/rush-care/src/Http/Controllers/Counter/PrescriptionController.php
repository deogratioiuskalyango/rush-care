<?php

namespace Botble\RushCare\Http\Controllers\Counter;

use Botble\RushCare\Models\Prescription;
use Botble\RushCare\Services\PrescriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

/** Prescription photos: owners and pharmacists only, served through here so every view is logged. */
class PrescriptionController extends Controller
{
    public function photo(Request $request, string $sale, PrescriptionService $rx): Response
    {
        abort_unless(Gate::allows('rc.view-prescriptions'), 403);
        $row = Prescription::query()->where('sale_id', $sale)->firstOrFail();
        $file = $rx->photo($row) ?? abort(404);
        $rx->viewed($row, (int) $request->user()?->getAuthIdentifier(), 'photo');

        return response($file[0], 200, [
            'Content-Type' => $file[1], 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }

    public function upload(Request $request, string $sale, PrescriptionService $rx): RedirectResponse
    {
        abort_unless(Gate::allows('rc.view-prescriptions'), 403);
        $row = Prescription::query()->where('sale_id', $sale)->firstOrFail();
        $request->validate(['photo' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:5120']], [], ['photo' => trans('plugins/rush-care::counter.rx.photo')]);
        $rx->attachPhoto($row, $request->file('photo'), (int) $request->user()?->getAuthIdentifier());

        return back()->with('status', trans('plugins/rush-care::counter.rx.photo_saved'));
    }
}
