<!DOCTYPE html>
<html {!! Theme::htmlAttributes() !!}>
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#1B4FD8">
    <link rel="icon" href="{{ Theme::asset()->url('images/favicon.ico') }}" sizes="48x48">
    <link rel="icon" type="image/png" href="{{ Theme::asset()->url('images/favicon-32.png') }}" sizes="32x32">
    <link rel="icon" type="image/png" href="{{ Theme::asset()->url('images/icon-192.png') }}" sizes="192x192">
    <link rel="apple-touch-icon" href="{{ Theme::asset()->url('images/apple-touch-icon.png') }}">
    <link rel="manifest" href="/site.webmanifest">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@500;600;700;800&display=swap" rel="stylesheet">
    {!! Theme::header() !!}
</head>
@php
    $shopOn = is_plugin_active('ecommerce');
    $cartCount = $shopOn ? Cart::instance('cart')->count() : 0;
    $navCategories = $shopOn
        ? \Botble\Ecommerce\Models\ProductCategory::query()
            ->wherePublished()
            ->where(fn ($q) => $q->where('parent_id', 0)->orWhereNull('parent_id'))
            ->orderBy('order')
            ->orderBy('name')
            ->limit(12)
            ->get()
        : collect();
    $customer = $shopOn ? auth('customer')->user() : null;
    $navPages = \Botble\Page\Models\Page::query()->wherePublished()->orderBy('name')->limit(12)->get(['id', 'name']);
@endphp
<body {!! Theme::bodyAttributes() !!}>
    {!! apply_filters(THEME_FRONT_BODY, null) !!}
    <a class="rc-skip" href="#main">{{ __('Skip to content') }}</a>

    <div class="rc-topbar">
        <div class="container-xl rc-topbar__inner">
            <p class="rc-topbar__promise">
                {!! Theme::partial('icon', ['name' => 'truck', 'size' => 16]) !!}
                <span>{{ rc_store('delivery_promise') }}</span>
                @if (rc_store('delivery_area'))
                    <span class="rc-topbar__sep" aria-hidden="true">·</span>
                    <span class="rc-topbar__area">{{ rc_store('delivery_area') }}</span>
                @endif
            </p>
            <ul class="rc-topbar__links">
                @if (rc_store('hours'))
                    <li>{!! Theme::partial('icon', ['name' => 'clock', 'size' => 15]) !!} {{ rc_store('hours') }}</li>
                @endif
                @if (rc_store('phone'))
                    <li><a href="tel:{{ preg_replace('/[^\d+]/', '', rc_store('phone')) }}">{!! Theme::partial('icon', ['name' => 'phone', 'size' => 15]) !!} {{ rc_store('phone') }}</a></li>
                @endif
                @if ($shopOn)
                    <li><a href="{{ route('public.orders.tracking') }}">{{ __('Track order') }}</a></li>
                @endif
            </ul>
        </div>
    </div>

    <header class="rc-header" data-rc-header>
        <div class="container-xl rc-header__bar">

            <a class="rc-logo" href="{{ BaseHelper::getHomepageUrl() }}" aria-label="{{ rc_store('name') }}">
                @if ($logo = Theme::getLogo())
                    {!! Theme::getLogoImage(['class' => 'rc-logo__img']) !!}
                @else
                    <img class="rc-logo__img" src="{{ Theme::asset()->url('images/logo.webp') }}" alt="{{ rc_store('name') ?: 'Rush Care' }}" width="162" height="40">
                @endif
            </a>

            <a class="rc-deliver" href="{{ route('public.rushcare.delivery') }}">
                {!! Theme::partial('icon', ['name' => 'pin', 'size' => 20]) !!}
                <span>
                    <small>{{ __('Deliver to') }}</small>
                    <strong>{{ rc_store('delivery_area') ?: __('Check your area') }}</strong>
                </span>
            </a>

            @if ($shopOn)
                <form class="rc-search bb-form-quick-search" action="{{ route('public.products') }}" method="GET" role="search"
                      data-ajax-url="{{ route('public.rushcare.ajax-search') }}">
                    <label class="visually-hidden" for="rc-q">{{ __('Search medicines and health products') }}</label>
                    {!! Theme::partial('icon', ['name' => 'search', 'size' => 20, 'class' => 'rc-search__icon']) !!}
                    <input id="rc-q" class="rc-search__input" type="search" name="q" value="{{ BaseHelper::stringify(request()->query('q')) }}"
                           placeholder="{{ __('Search medicines, brands, health products…') }}" autocomplete="off">
                    <button class="rc-search__btn" type="submit">{{ __('Search') }}</button>
                    <div class="bb-quick-search-results rc-search__results"></div>
                </form>
            @endif

            <nav class="rc-actions" aria-label="{{ __('Account and cart') }}">
                <a class="rc-btn rc-btn--rx" href="{{ route('public.rushcare.prescription') }}">
                    {!! Theme::partial('icon', ['name' => 'rx', 'size' => 18]) !!}
                    <span>{{ __('Upload prescription') }}</span>
                </a>
                @if ($shopOn)
                    <a class="rc-action" href="{{ $customer ? route('customer.overview') : route('customer.login') }}">
                        {!! Theme::partial('icon', ['name' => 'user']) !!}
                        <span><small>{{ $customer ? __('Hello, :name', ['name' => \Illuminate\Support\Str::limit($customer->name, 12)]) : __('Hello, sign in') }}</small><strong>{{ __('Account & orders') }}</strong></span>
                    </a>
                    <a class="rc-action rc-action--cart" href="{{ route('public.cart') }}" aria-label="{{ __('Cart') }}">
                        <span class="rc-cart-icon">
                            {!! Theme::partial('icon', ['name' => 'cart', 'size' => 26]) !!}
                            <span class="rc-cart-count" data-bb-value="cart-count">{{ $cartCount }}</span>
                        </span>
                        <strong>{{ __('Cart') }}</strong>
                    </a>
                @endif
            </nav>
        </div>

        <nav class="rc-catnav" aria-label="{{ __('Shop by category') }}">
            <div class="container-xl rc-catnav__inner" data-rc-scroller>
                <button class="rc-catnav__all" type="button" data-rc-drawer-open aria-controls="rc-drawer">
                    {!! Theme::partial('icon', ['name' => 'menu', 'size' => 18]) !!} {{ __('Menu') }}
                </button>
                @if ($shopOn)
                    <a href="{{ route('public.products') }}">{{ __('All products') }}</a>
                @endif
                @foreach ($navCategories as $category)
                    <a href="{{ $category->url }}" data-rc-mega-trigger="{{ $category->getKey() }}" aria-haspopup="true" aria-expanded="false" aria-controls="rc-mega-{{ $category->getKey() }}">{{ $category->name }}</a>
                @endforeach
            </div>
        </nav>

        @if ($shopOn)
            {!! Theme::partial('mega-menu', compact('navCategories')) !!}
        @endif
    </header>
    {{-- Outside the header so it dims the page but not the header (z-index 49 < header 50). --}}
    @if ($shopOn && $navCategories->isNotEmpty())
        <div class="rc-mega-scrim" data-rc-mega-scrim hidden></div>
    @endif

    @php
        // Legal pages sit apart at the bottom of the menu; every other published page is "About Rush Care".
        $policySlugs = ['privacy-notice', 'terms-of-sale', 'returns-and-refunds'];
        [$policyPages, $companyPages] = $navPages->partition(fn ($p) => in_array(\Illuminate\Support\Str::afterLast(rtrim((string) $p->url, '/'), '/'), $policySlugs, true));
        $menuLink = fn (string $url, string $icon, string $label, bool $external = false) => '<li><a href="'.e($url).'"'.($external ? ' target="_blank" rel="noopener"' : '').'>'.Theme::partial('icon', ['name' => $icon, 'size' => 20]).'<span>'.e($label).'</span></a></li>';
    @endphp
    <div class="rc-drawer" id="rc-drawer" hidden data-rc-drawer>
        <div class="rc-drawer__scrim" data-rc-drawer-close></div>
        <aside class="rc-drawer__panel" role="dialog" aria-modal="true" aria-labelledby="rc-drawer-title">
            <div class="rc-drawer__head">
                <p id="rc-drawer-title">{{ $customer ? __('Hello, :name', ['name' => \Illuminate\Support\Str::limit($customer->name, 20)]) : __('Menu') }}</p>
                <button class="rc-iconbtn" type="button" data-rc-drawer-close aria-label="{{ __('Close menu') }}">{!! Theme::partial('icon', ['name' => 'close']) !!}</button>
            </div>
            <div class="rc-drawer__body">
                @if ($shopOn)
                    <div class="rc-drawer__account">
                        @if ($customer)
                            <a class="rc-btn rc-btn--ghost" href="{{ route('customer.orders') }}">{!! Theme::partial('icon', ['name' => 'box', 'size' => 18]) !!} {{ __('My orders') }}</a>
                            <a class="rc-btn rc-btn--ghost" href="{{ route('customer.overview') }}">{!! Theme::partial('icon', ['name' => 'user', 'size' => 18]) !!} {{ __('My account') }}</a>
                        @else
                            <a class="rc-btn rc-btn--primary" href="{{ route('customer.login') }}">{!! Theme::partial('icon', ['name' => 'user', 'size' => 18]) !!} {{ __('Sign in') }}</a>
                            <a class="rc-btn rc-btn--ghost" href="{{ route('customer.register') }}">{{ __('Create account') }}</a>
                        @endif
                    </div>

                    <p class="rc-drawer__label" id="rc-menu-shop">{{ __('Shop') }}</p>
                    <ul aria-labelledby="rc-menu-shop">
                        {!! $menuLink(route('public.products'), 'grid', __('All products')) !!}
                        @forelse ($navCategories as $category)
                            {!! $menuLink($category->url, rc_category_icon($category->name), $category->name) !!}
                        @empty
                            <li class="rc-muted">{{ rc_setup_hint(__('Categories appear here once you add them in Ecommerce → Product categories.'), __('More categories are coming soon.')) }}</li>
                        @endforelse
                    </ul>
                @endif

                <p class="rc-drawer__label" id="rc-menu-help">{{ __('Get help') }}</p>
                <ul aria-labelledby="rc-menu-help">
                    {!! $menuLink(route('public.rushcare.prescription'), 'rx', __('Upload a prescription')) !!}
                    @if ($shopOn)
                        {!! $menuLink(route('public.orders.tracking'), 'truck', __('Track an order')) !!}
                    @endif
                    {!! $menuLink(route('public.rushcare.delivery'), 'pin', __('Delivery areas and fees')) !!}
                    @if (rc_whatsapp_url())
                        {!! $menuLink(rc_whatsapp_url(__('Hello Rush Care, I need help with an order.')), 'chat', __('Ask a pharmacist on WhatsApp'), true) !!}
                    @endif
                    {!! $menuLink(route('public.rushcare.contact'), 'phone', __('Contact us')) !!}
                </ul>

                <nav class="rc-drawer__more" aria-label="{{ __('About Rush Care') }}">
                    @foreach ($companyPages as $page)
                        <a href="{{ $page->url }}">{{ $page->name }}</a>
                    @endforeach
                    @if (is_plugin_active('blog'))<a href="{{ route('public.rushcare.blog') }}">{{ __('Health blog') }}</a>@endif
                    @if (is_plugin_active('career'))<a href="{{ route('public.careers') }}">{{ __('Careers') }}</a>@endif
                </nav>
                @if ($policyPages->isNotEmpty())
                    <nav class="rc-drawer__more rc-drawer__more--legal" aria-label="{{ __('Policies') }}">
                        @foreach ($policyPages as $page)
                            <a href="{{ $page->url }}">{{ $page->name }}</a>
                        @endforeach
                    </nav>
                @endif
            </div>
        </aside>
    </div>
