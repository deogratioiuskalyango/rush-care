<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#1B4FD8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · {{ trans('plugins/rush-care::counter.app') }}</title>
    <link rel="manifest" href="{{ route('rush-care.counter.manifest') }}">
    <link rel="icon" href="/favicon.ico" sizes="48x48">
    <link rel="icon" type="image/png" href="/favicon-32.png" sizes="32x32">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <style>{!! file_get_contents(plugin_path('rush-care/resources/css/tokens.css')) !!}{!! file_get_contents(plugin_path('rush-care/resources/css/counter.css')) !!}</style>
    @stack('head')
</head>
<body>
@php
    $rcT = fn ($k, $r = []) => trans('plugins/rush-care::counter.'.$k, $r);
    $rcRole = app(\Botble\RushCare\Support\ShopContext::class)->role();
    $rcIsOwner = Gate::allows('rc.view-owner');
    $rcIcons = [
        'today' => '<path d="M3 13h4v8H3zM10 8h4v13h-4zM17 3h4v18h-4z"/>',
        'sell' => '<path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.6L21 8H6"/><circle cx="10" cy="20.5" r="1"/><circle cx="17" cy="20.5" r="1"/>',
        'sales' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6M9 16h3"/>',
        'stock' => '<path d="M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8"/>',
        'stock_in' => '<path d="M12 4v12M6 10l6 6 6-6M4 20h16"/>',
        'products' => '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.2"/>',
        'import' => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9zM14 3v6h6M12 18v-6M9 15l3 3 3-3"/>',
        'team' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.5a3.5 3.5 0 0 1 0 7M21.5 20a6.5 6.5 0 0 0-4-6"/>',
        'close' => '<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9v.01M18 15v.01"/>',
        'credit' => '<path d="M4 4h12a2 2 0 0 1 2 2v14H6a2 2 0 0 1-2-2zM18 8h2v12M8 9h6M8 13h6"/>',
        'audit' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'records' => '<path d="M6 3h9l4 4v14H6zM14 3v5h5M9 13h7M9 17h7"/>',
        'billing' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/>',
        'help' => '<path d="M21 12a8.5 8.5 0 0 1-12.6 7.4L3 21l1.6-5.4A8.5 8.5 0 1 1 21 12z"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .8-1 1.5v.2M12 16.5v.01"/>',
        'more' => '<circle cx="5" cy="12" r="1.2"/><circle cx="12" cy="12" r="1.2"/><circle cx="19" cy="12" r="1.2"/>',
    ];
    $rcIcon = fn ($k) => '<svg class="rc-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$rcIcons[$k].'</svg>';
    $rcNav = array_filter([
        'today' => $rcIsOwner ? 'rush-care.counter.owner' : null,
        'sell' => 'rush-care.counter.sell',
        'sales' => 'rush-care.counter.sales',
        'stock' => $canManageStock ? 'rush-care.counter.stock' : null,
        'stock_in' => $canManageStock ? 'rush-care.counter.stock-in' : null,
        'products' => $canManageStock ? 'rush-care.counter.products' : null,
        'import' => $canManageStock ? 'rush-care.counter.import' : null,
        'close' => Gate::allows('rc.count-cash') ? 'rush-care.counter.close' : null,
        'credit' => Gate::allows('rc.take-repayment') ? 'rush-care.counter.credit' : null,
        'audit' => Gate::allows('rc.view-audit') ? 'rush-care.counter.audit' : null,
        'records' => Gate::allows('rc.export-records') ? 'rush-care.counter.records' : null,
        'team' => Gate::allows('rc.manage-staff') ? 'rush-care.counter.team' : null,
        'billing' => Gate::allows('rc.manage-billing') ? 'rush-care.counter.billing' : null,
    ]);
    // Payment due or read-only: owners see it on every page (attendants can't pay, so they don't).
    $rcBill = Gate::allows('rc.manage-billing') ? app(\Botble\RushCare\Services\BillingService::class)->status($shop) : null;
    $rcHelpNo = preg_replace('/\D/', '', (string) config('plugins.rush-care.rush-care.support_whatsapp'));
    $rcHelp = $rcHelpNo !== '' ? 'https://wa.me/'.$rcHelpNo.'?text='.rawurlencode($rcT('help.message', ['shop' => $shop->name])) : null;
    // Phones get four tabs at most; the rest go under More.
    $rcTabs = array_slice($rcNav, 0, 4, true);
    $rcMore = array_diff_key($rcNav, $rcTabs);
    $rcHere = fn ($route) => request()->routeIs($route) || ($route === 'rush-care.counter.sales' && request()->routeIs('rush-care.counter.sale'))
        || ($route === 'rush-care.counter.credit' && request()->routeIs('rush-care.counter.customer'))
        || ($route === 'rush-care.counter.stock' && request()->routeIs('rush-care.counter.adjust'))
        || ($route === 'rush-care.counter.products' && request()->routeIs('rush-care.counter.product'));
@endphp
<aside class="rc-rail" aria-label="{{ $rcT('app') }}">
    <a class="rc-rail__logo" href="{{ route($rcIsOwner ? 'rush-care.counter.owner' : 'rush-care.counter.sell') }}"><img src="/brand/logo-light.png" alt="{{ $rcT('app') }}" width="138" height="34"></a>
    <div class="rc-rail__shop"><strong>{{ $shop->name }}</strong><span>{{ $rcT('roles.'.$rcRole) }}</span></div>
    <nav aria-label="{{ $rcT('nav.label') }}">
        @foreach ($rcNav as $key => $route)
            <a href="{{ route($route) }}" @if ($rcHere($route)) aria-current="page" @endif>{!! $rcIcon($key) !!}{{ $rcT('nav.'.$key) }}</a>
        @endforeach
    </nav>
    <div class="rc-rail__foot">
        <strong>{{ auth()->user()?->name }}</strong>
        @if ($rcHelp)<a href="{{ $rcHelp }}" class="rc-rail__out" target="_blank" rel="noopener">{{ $rcT('help.link') }}</a>@endif
        <a href="{{ route('access.logout') }}" class="rc-rail__out">{{ $rcT('nav.sign_out') }}</a>
        <a href="https://contra.com/deogratious_j_khvfa2qr" class="rc-rail__credit" target="_blank" rel="noopener nofollow">{{ $rcT('built_by', ['name' => 'Deogratious KJ']) }}</a>
    </div>
</aside>
<div class="rc-shell">
    <header class="rc-top">
        <div class="rc-top__row">
            <img class="rc-top__mark" src="/brand/logo-mark.png" alt="" width="30" height="30">
            <div class="rc-top__titles">
                <h1 class="rc-top__title">@yield('title')</h1>
                <div class="rc-top__shop">{{ $shop->name }}</div>
            </div>
            @yield('top-right')
        </div>
    </header>
    @if ($rcBill && $rcBill['state'] !== 'active' && ! request()->routeIs('rush-care.counter.billing'))
        <div class="rc-banner rc-banner--{{ $rcBill['state'] === 'read_only' ? 'danger' : 'warn' }}" role="status">
            <span>{{ $rcT('billing.banner_'.$rcBill['state'], ['date' => \Carbon\Carbon::parse($rcBill['paid_until'])->addDays(\Botble\RushCare\Services\BillingService::prices()['grace_days'])->format('j M')]) }}</span>
            <a href="{{ route('rush-care.counter.billing') }}">{{ $rcT('billing.pay_now') }}</a>
        </div>
    @endif
    @yield('content')
</div>
<nav class="rc-tabs" aria-label="{{ $rcT('nav.label') }}">
    @foreach ($rcTabs as $key => $route)
        <a href="{{ route($route) }}" @if ($rcHere($route)) aria-current="page" @endif>{!! $rcIcon($key) !!}{{ $rcT('nav.'.$key) }}</a>
    @endforeach
    <a href="#rc-more" aria-haspopup="dialog" data-more @if ($rcMore && collect($rcMore)->contains(fn ($r) => $rcHere($r))) aria-current="page" @endif>{!! $rcIcon('more') !!}{{ $rcT('nav.more') }}</a>
</nav>
<dialog id="rc-more" class="rc-dialog rc-more" aria-labelledby="rc-more-title">
    <h2 id="rc-more-title">{{ $shop->name }}</h2>
    <p class="rc-muted">{{ auth()->user()?->name }} · {{ $rcT('roles.'.$rcRole) }}</p>
    <div class="rc-stack">
        @foreach ($rcMore as $key => $route)
            <a class="rc-btn rc-btn--secondary" href="{{ route($route) }}">{!! $rcIcon($key) !!}{{ $rcT('nav.'.$key) }}</a>
        @endforeach
        @if ($rcHelp)<a class="rc-btn rc-btn--secondary" href="{{ $rcHelp }}" target="_blank" rel="noopener">{!! $rcIcon('help') !!}{{ $rcT('help.link') }}</a>@endif
        <a class="rc-btn rc-btn--secondary" href="{{ route('access.logout') }}">{{ $rcT('nav.sign_out') }}</a>
        <button type="button" class="rc-btn rc-btn--secondary" data-more-close>{{ $rcT('sell.close') }}</button>
    </div>
</dialog>
<script>
document.querySelector('[data-more]').addEventListener('click', (e) => { e.preventDefault(); document.getElementById('rc-more').showModal(); });
document.querySelector('[data-more-close]').addEventListener('click', () => document.getElementById('rc-more').close());
</script>
@stack('scripts')
</body>
</html>
