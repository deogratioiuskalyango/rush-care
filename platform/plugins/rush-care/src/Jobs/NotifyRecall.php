<?php

namespace Botble\RushCare\Jobs;

use Botble\RushCare\Contracts\MessagingProvider;
use Botble\RushCare\Models\Recall;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Tells each affected shop's owner about a recall, on the summary phone. A failed send doesn't undo the block. */
class NotifyRecall implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** @param  list<string>  $shopIds */
    public function __construct(public string $recallId, public array $shopIds) {}

    public function handle(MessagingProvider $messages): void
    {
        $recall = Recall::query()->with('product')->findOrFail($this->recallId);
        foreach (DB::table('rc_shops')->whereIn('id', $this->shopIds)->whereNotNull('summary_phone')->get(['id', 'summary_phone']) as $shop) {
            $batches = DB::table('rc_batches as b')->join('rc_shop_products as sp', 'sp.id', '=', 'b.shop_product_id')
                ->where('b.shop_id', $shop->id)->where('sp.product_id', $recall->product_id)->whereIn('b.batch_no', $recall->batch_nos)
                ->pluck('b.batch_no')->implode(', ');
            try {
                $messages->send((string) $shop->summary_phone, trans('plugins/rush-care::counter.recall.message', [
                    'product' => $recall->product->name, 'batches' => $batches, 'url' => $recall->source_url,
                ]));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
