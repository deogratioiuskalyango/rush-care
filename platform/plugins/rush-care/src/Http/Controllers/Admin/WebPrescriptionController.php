<?php

namespace Botble\RushCare\Http\Controllers\Admin;

use Botble\Base\Http\Controllers\BaseController;
use Botble\RushCare\Models\WebPrescription;
use Botble\RushCare\Services\WebPrescriptionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Pharmacists check website prescriptions. Every photo view is logged. */
class WebPrescriptionController extends BaseController
{
    public function index(Request $request): View
    {
        $this->pageTitle(trans('plugins/rush-care::storefront.rx.admin.title'));
        $status = in_array($request->query('status'), ['received', 'checked', 'rejected'], true) ? $request->query('status') : 'received';

        return view('plugins/rush-care::admin.prescriptions.index', [
            'status' => $status,
            'prescriptions' => WebPrescription::query()->where('status', $status)->latest()->paginate(30)->withQueryString(),
        ]);
    }

    public function photo(Request $request, WebPrescription $prescription, WebPrescriptionService $service): Response
    {
        $photo = $service->photo($prescription, (int) $request->user()->getKey());
        abort_if($photo === null, 404);

        return response($photo[0], 200, [
            'Content-Type' => $photo[1],
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function review(Request $request, WebPrescription $prescription, WebPrescriptionService $service): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:checked,rejected'],
            'review_note' => ['nullable', 'string', 'max:300', 'required_if:status,rejected'],
        ]);
        $service->review($prescription, $data['status'], (int) $request->user()->getKey(), $data['review_note'] ?? null);

        return back()->with('rc_ok', trans('plugins/rush-care::storefront.rx.admin.saved', ['ref' => $prescription->reference]));
    }
}
