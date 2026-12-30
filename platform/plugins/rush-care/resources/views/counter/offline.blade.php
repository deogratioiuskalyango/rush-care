@php($t = fn ($k) => trans('plugins/rush-care::counter.offline.'.$k))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#1B4FD8">
    <title>{{ $t('title') }} · Rush Care</title>
    <style>{!! file_get_contents(plugin_path('rush-care/resources/css/tokens.css')) !!}{!! file_get_contents(plugin_path('rush-care/resources/css/counter.css')) !!}</style>
</head>
<body>
<main class="rc-main rc-narrow">
    <div class="rc-panel rc-empty" style="margin-top: var(--rc-space-6)">
        <img src="/brand/logo.png" alt="Rush Care" width="130" height="32" style="margin-bottom: var(--rc-space-4)">
        <h1 style="margin-bottom: var(--rc-space-2)">{{ $t('title') }}</h1>
        <p>{{ $t('body') }}</p>
        <a class="rc-btn" href="{{ route('rush-care.counter.sell', [], false) }}">{{ $t('sell') }}</a>
    </div>
</main>
</body>
</html>
