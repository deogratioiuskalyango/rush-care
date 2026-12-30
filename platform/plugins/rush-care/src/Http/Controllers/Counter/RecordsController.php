<?php

namespace Botble\RushCare\Http\Controllers\Counter;

use Barryvdh\DomPDF\Facade\Pdf;
use Botble\RushCare\Domain\BusinessDate;
use Botble\RushCare\Models\AuditLog;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Services\RecordsService;
use Botble\RushCare\Support\ShopContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Records for inspectors and the owner: pick a record and dates, download CSV or PDF. Each download is logged. */
class RecordsController extends Controller
{
    private const MAX_DAYS = 366;

    /** dompdf holds the whole table in memory; past this, the spreadsheet is the only safe format. */
    private const PDF_MAX_ROWS = 3000;

    public function __construct(private readonly ShopContext $context) {}

    public function index(): View
    {
        abort_unless(Gate::allows('rc.export-records'), 403);
        $today = BusinessDate::of(now(), 'Africa/Kampala');

        return view('plugins/rush-care::counter.records', [
            'shop' => Shop::query()->findOrFail($this->context->requireShopId()),
            'canManageStock' => Gate::allows('rc.manage-stock'),
            'types' => RecordsService::TYPES, 'from' => substr($today, 0, 8).'01', 'to' => $today,
        ]);
    }

    public function download(Request $request, RecordsService $records): Response
    {
        abort_unless(Gate::allows('rc.export-records'), 403);
        $data = $request->validate([
            'type' => ['required', Rule::in(RecordsService::TYPES)],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'format' => ['required', Rule::in(['csv', 'pdf'])],
        ]);
        if ((strtotime($data['to']) - strtotime($data['from'])) / 86400 >= self::MAX_DAYS) {
            return back()->withInput()->withErrors(['to' => trans('plugins/rush-care::counter.records.too_long')]);
        }

        $shop = Shop::query()->findOrFail($this->context->requireShopId());
        [$head, $rows] = $records->build($data['type'], $data['from'], $data['to']);
        if ($data['format'] === 'pdf' && count($rows) > self::PDF_MAX_ROWS) {
            return back()->withInput()->withErrors(['to' => trans('plugins/rush-care::counter.records.too_many_for_pdf', ['count' => number_format(count($rows))])]);
        }
        AuditLog::query()->create([
            'actor_type' => 'user', 'actor_id' => (string) $request->user()?->getAuthIdentifier(), 'action' => 'records.export',
            'subject_type' => 'records', 'subject_id' => $data['type'], 'after' => $data + ['rows' => count($rows)], 'occurred_at' => now(),
        ]);
        $name = "rush-care-{$data['type']}-{$data['from']}-to-{$data['to']}";
        $headers = ['Cache-Control' => 'private, no-store'];

        if ($data['format'] === 'csv') {
            return response()->streamDownload(function () use ($head, $rows): void {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF"); // so Excel reads UTF-8 names correctly
                fputcsv($out, $head, escape: '');
                foreach ($rows as $r) {
                    // Spreadsheet formula injection: a cell starting with = + - @ is read as a formula.
                    fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, $r), escape: '');
                }
                fclose($out);
            }, $name.'.csv', $headers + ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return Pdf::loadView('plugins/rush-care::exports.records', [
            'shop' => $shop, 'title' => trans('plugins/rush-care::counter.records.types.'.$data['type']),
            'from' => $data['from'], 'to' => $data['to'], 'head' => $head, 'rows' => $rows,
            'printed' => now('Africa/Kampala')->format('j M Y H:i'),
        ])->setOption('isFontSubsettingEnabled', true)->setPaper('a4', count($head) > 6 ? 'landscape' : 'portrait')->download($name.'.pdf')->withHeaders($headers);
    }
}
