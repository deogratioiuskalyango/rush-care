@php($t = fn ($k, $r = []) => trans('plugins/rush-care::counter.'.$k, $r))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#1B4FD8">
    <title>{{ $t('nav.sell') }} · {{ $t('app') }}</title>
    <link rel="manifest" href="{{ route('rush-care.counter.manifest') }}">
    <link rel="icon" type="image/png" href="/favicon-32.png" sizes="32x32">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <style>{!! file_get_contents(plugin_path('rush-care/resources/css/tokens.css')) !!}{!! file_get_contents(plugin_path('rush-care/resources/css/counter.css')) !!}</style>
</head>
<body class="rc-device">
<div class="rc-shell">
    <header class="rc-top">
        <div class="rc-top__row">
            <img class="rc-top__mark" src="/brand/logo-mark.png" alt="" width="30" height="30">
            <div class="rc-top__titles">
                <h1 class="rc-top__title" id="rc-who-title">{{ $t('nav.sell') }}</h1>
                <div class="rc-top__shop" id="rc-shop-name">{{ $t('app') }}</div>
            </div>
            <button type="button" id="rc-switch" class="rc-btn rc-btn--secondary rc-btn--sm rc-btn--inline" hidden>{{ $t('device.switch') }}</button>
            <button type="button" id="rc-sync" class="rc-pill rc-pill--warn">{{ $t('sync.never') }}</button>
        </div>
    </header>

    <main id="rc-pair" class="rc-main rc-narrow" hidden>
        <form id="rc-pair-form" class="rc-panel" novalidate>
            <h2 style="margin-top: 0">{{ $t('device.title') }}</h2>
            <p class="rc-muted">{{ $t('device.intro') }}</p>
            <label class="rc-field"><span>{{ $t('device.code') }}</span>
                <input id="rc-pair-code" class="rc-input rc-input--big rc-num" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="\d{6}" required aria-describedby="rc-pair-error"></label>
            <div id="rc-pair-error" class="rc-error" role="alert"></div>
            <button class="rc-btn" type="submit">{{ $t('device.pair') }}</button>
        </form>
    </main>

    <main id="rc-who" class="rc-main rc-narrow" hidden>
        <h2 style="margin-top: 0">{{ $t('device.who') }}</h2>
        <div id="rc-who-list" class="rc-stack"></div>
        <form id="rc-pin-form" class="rc-panel" hidden style="margin-top: var(--rc-space-4)" novalidate>
            <label class="rc-field"><span id="rc-pin-label"></span>
                <input id="rc-pin" type="password" class="rc-input rc-input--big rc-num" inputmode="numeric" autocomplete="off" maxlength="6" aria-describedby="rc-pin-error"></label>
            <div id="rc-pin-error" class="rc-error" role="alert"></div>
            <button class="rc-btn" type="submit">{{ $t('device.sign_in') }}</button>
        </form>
    </main>

    <div id="rc-app" hidden>
        @include('plugins/rush-care::counter._sell')
    </div>
</div>
<script>window.RC = @json($boot);</script>
<script type="module" src="{{ route('rush-care.counter.asset', 'app.js') }}"></script>
</body>
</html>
