<?php

namespace Botble\RushCare\Http\Controllers\Counter;

use Botble\RushCare\Domain\OpeningStockRow;
use Botble\RushCare\Services\OpeningStockImport;
use Botble\RushCare\Services\StockService;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Opening stock from a file: upload → preview with row errors → confirm. */
class ImportController extends Controller
{
    private const SESSION = 'rc_import_rows';

    public function __construct(private StockService $stock, private OpeningStockImport $import) {}

    public function create(Request $request): View
    {
        abort_unless(Gate::allows('rc.manage-stock'), 403);
        /** @var list<array<string, mixed>>|null $rows */
        $rows = $request->session()->get(self::SESSION);

        return view('plugins/rush-care::counter.import', [
            'shop' => $this->stock->shop(), 'canManageStock' => true,
            'preview' => $rows === null ? null : $this->import->preview($rows),
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('rc.manage-stock'), 403);
        $request->validate(['file' => ['required', 'file', 'max:2048', 'mimes:csv,txt,xlsx']], [], ['file' => trans('plugins/rush-care::counter.import.file')]);
        $file = $request->file('file');
        $ext = strtolower((string) $file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';

        try {
            $rows = $this->import->read((string) $file->getRealPath(), $ext);
        } catch (DomainException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['file' => trans('plugins/rush-care::counter.import.unreadable')]);
        }
        $request->session()->put(self::SESSION, $rows);

        return redirect()->route('rush-care.counter.import');
    }

    public function confirm(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('rc.manage-stock'), 403);
        /** @var list<array<string, mixed>>|null $rows */
        $rows = $request->session()->pull(self::SESSION);
        if ($rows === null) {
            return redirect()->route('rush-care.counter.import');
        }

        try {
            $result = $this->import->apply($rows, (int) auth()->id());
        } catch (DomainException $e) {
            $request->session()->put(self::SESSION, $rows);

            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('rush-care.counter.stock')->with('status', trans('plugins/rush-care::counter.import.done', $result));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION);

        return redirect()->route('rush-care.counter.import');
    }

    public function template(): StreamedResponse
    {
        abort_unless(Gate::allows('rc.manage-stock'), 403);

        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, OpeningStockRow::COLUMNS, escape: '');
            fputcsv($out, ['Paracetamol 500 mg tablets', '100', '50', 'PCM-2401', '31/12/2027', '300', '60'], escape: '');
            fputcsv($out, ['Cotton wool 100 g', '3000', '5', '', '', '', ''], escape: '');
            fclose($out);
        }, 'rush-care-opening-stock.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }
}
