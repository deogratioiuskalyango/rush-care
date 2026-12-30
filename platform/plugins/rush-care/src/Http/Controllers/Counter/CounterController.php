<?php

namespace Botble\RushCare\Http\Controllers\Counter;

use Botble\RushCare\Services\StockService;
use Botble\RushCare\Support\ShopContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

class CounterController extends Controller
{
    /** Counter scripts the browser may load (no directory walking). */
    private const ASSETS = ['app.js', 'db.js', 'sync.js', 'outbox.js', 'rules.js', 'money.js', 'uuid7.js', 'pin.js'];

    public function sell(StockService $stock, ShopContext $context): View
    {
        $shop = $stock->shop();

        return view('plugins/rush-care::counter.sell', [
            'shop' => $shop,
            'canManageStock' => Gate::allows('rc.manage-stock'),
            'boot' => [
                'shopId' => $shop->id,
                't' => trans('plugins/rush-care::counter'),
                // null = no limit. Signed-in attendants can't discount; owners and pharmacists can.
                'discountLimit' => Gate::allows('rc.void-sale') ? null : 0,
                'amrPrompt' => self::amrPromptOn(),
                'urls' => [
                    'pull' => route('rush-care.counter.sync.pull'),
                    'push' => route('rush-care.counter.sync.push'),
                    'sw' => route('rush-care.counter.sw'),
                    'scope' => '/counter',
                ],
            ],
        ]);
    }

    /** Unreviewed clinical text never reaches a live shop: approved, or a developer's machine. */
    public static function amrPromptOn(): bool
    {
        return (bool) config('plugins.rush-care.rush-care.clinical.amr_prompt_approved') || app()->environment('local', 'testing');
    }

    public function asset(string $file): Response
    {
        abort_unless(in_array($file, self::ASSETS, true), 404);

        return response((string) file_get_contents(plugin_path('rush-care/resources/counter/'.$file)), 200, [
            'Content-Type' => 'text/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** A paired shop phone. No session: the page is a shell, the token lives in IndexedDB. */
    public function device(): View
    {
        return view('plugins/rush-care::counter.device', ['boot' => [
            'mode' => 'device', 'shopId' => 'device', 'amrPrompt' => self::amrPromptOn(),
            't' => trans('plugins/rush-care::counter'),
            'urls' => [
                'pair' => route('rush-care.api.pair'),
                'pull' => route('rush-care.api.sync.pull'),
                'push' => route('rush-care.api.sync.push'),
                'sw' => route('rush-care.counter.sw'),
                'scope' => '/counter',
            ],
        ]]);
    }

    /** Shown by the service worker when a counter page can't load and has no cached copy. No session needed. */
    public function offline(): Response
    {
        return response()->view('plugins/rush-care::counter.offline', [], 200, ['Cache-Control' => 'no-cache']);
    }

    public function serviceWorker(): Response
    {
        return response((string) file_get_contents(plugin_path('rush-care/resources/counter/sw.js')), 200, [
            'Content-Type' => 'text/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'Service-Worker-Allowed' => '/counter',
        ]);
    }

    public function manifest(): JsonResponse
    {
        return response()->json([
            'name' => 'Rush Care counter',
            'short_name' => 'Rush Care',
            'start_url' => route('rush-care.counter.sell', [], false),
            'scope' => '/counter',
            'display' => 'standalone',
            'background_color' => '#F3F6FB',
            'theme_color' => '#1B4FD8',
            'icons' => [
                ['src' => '/favicon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/favicon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
                ['src' => '/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }
}
