@php($t = fn ($k, $r = []) => trans('plugins/rush-care::auth.code.'.$k, $r))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0F1E45">
    <title>{{ $t('title') }} · Rush Care</title>
    <link rel="icon" href="/favicon.ico" sizes="48x48">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <style>{!! file_get_contents(plugin_path('rush-care/resources/css/tokens.css')) !!}{!! file_get_contents(plugin_path('rush-care/resources/css/counter.css')) !!}</style>
</head>
<body>
<main class="rc-main rc-narrow" style="padding-top: var(--rc-space-6)">
    <img src="/brand/logo-mark.png" alt="Rush Care" width="44" height="44">
    <h1>{{ $t('title') }}</h1>
    <p>{{ $t('intro', ['email' => $email]) }}</p>
    @if (session('status'))<div class="rc-alert rc-alert--ok" role="status">{{ session('status') }}</div>@endif
    @if (session('rc_code_error'))<div class="rc-alert rc-alert--warn" role="alert">{{ session('rc_code_error') }}</div>@endif

    <form method="post" action="{{ route('rush-care.login-code.verify') }}" class="rc-panel" novalidate>
        @csrf
        <label class="rc-field"><span>{{ $t('label') }}</span>
            <input name="code" class="rc-input rc-num" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus
                   style="font-size: 1.75rem; letter-spacing: .2em" @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
            @error('code')<div class="rc-error" id="code-error">{{ $message }}</div>@enderror</label>
        <label class="rc-choice"><input type="checkbox" name="trust" value="1">
            <span>{{ $t('trust', ['days' => \Botble\RushCare\Services\LoginSecurityService::settings()['trust_days']]) }}<small>{{ $t('trust_hint') }}</small></span></label>
        <button class="rc-btn" type="submit">{{ $t('submit') }}</button>
    </form>

    <form method="post" action="{{ route('rush-care.login-code.resend') }}" style="margin-top: var(--rc-space-4)">@csrf
        <button class="rc-btn rc-btn--secondary" type="submit">{{ $t('resend') }}</button></form>
    <a class="rc-btn rc-btn--ghost" style="margin-top: var(--rc-space-3)" href="{{ route('access.logout') }}">{{ $t('sign_out') }}</a>
</main>
</body>
</html>
