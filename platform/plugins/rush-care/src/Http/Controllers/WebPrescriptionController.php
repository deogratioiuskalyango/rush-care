<?php

namespace Botble\RushCare\Http\Controllers;

use Botble\RushCare\Services\WebPrescriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** The upload form on /upload-prescription. The browser session remembers it for checkout. */
class WebPrescriptionController extends Controller
{
    public function store(Request $request, WebPrescriptionService $prescriptions): RedirectResponse
    {
        $data = $request->validate([
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:8192'],
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9 ]{9,16}$/'],
            'area' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
            'consent' => ['accepted'],
        ], [], trans('plugins/rush-care::storefront.rx.fields'));

        $rx = $prescriptions->store($request->file('photo'), $data);
        $request->session()->push(WebPrescriptionService::SESSION_KEY, $rx->id);

        return redirect()->route('public.rushcare.prescription')
            ->with('rc_rx_reference', $rx->reference);
    }
}
