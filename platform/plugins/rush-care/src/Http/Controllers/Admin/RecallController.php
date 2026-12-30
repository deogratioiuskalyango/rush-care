<?php

namespace Botble\RushCare\Http\Controllers\Admin;

use Botble\Base\Http\Controllers\BaseController;
use Botble\RushCare\Models\Product;
use Botble\RushCare\Models\Recall;
use Botble\RushCare\Services\RecallService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** NDA recalls, entered by Rush Care staff. Saving blocks the batches in every shop at once. */
class RecallController extends BaseController
{
    public function index(): View
    {
        $this->pageTitle(__('Recalls'));

        return view('plugins/rush-care::admin.recalls.index', [
            'recalls' => Recall::query()->with('product')->latest()->paginate(30),
            'products' => Product::query()->orderBy('name')->get(['id', 'name', 'strength']),
        ]);
    }

    public function store(Request $request, RecallService $recalls): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'uuid', 'exists:rc_products,id'],
            'batch_nos' => ['required', 'string', 'max:2000'],
            'source_url' => ['required', 'url:https', 'max:500'],
            'issued_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:300'],
        ], [], ['batch_nos' => __('batch numbers'), 'source_url' => __('NDA notice link')]);

        $batches = RecallService::batchList($data['batch_nos']);
        if ($batches === [] || count($batches) > 200) {
            return back()->withInput()->withErrors(['batch_nos' => __('Enter between 1 and 200 batch numbers.')]);
        }

        $recall = $recalls->issue($data['product_id'], $batches, $data['source_url'], $data['issued_on'], $data['note'] ?? null, (int) $request->user()->getKey());

        return redirect()->route('rush-care.recalls.index')
            ->with('rc_ok', __('Recall saved. :count batches blocked in shops; phones get it on their next sync.', ['count' => $recall->batches_blocked]));
    }
}
