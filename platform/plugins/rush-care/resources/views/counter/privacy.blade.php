@php($t = fn ($k) => trans('plugins/rush-care::counter.notice.'.$k))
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
<main class="rc-main rc-narrow rc-prose">
    <img src="/brand/logo.png" alt="Rush Care" width="130" height="32" style="margin: var(--rc-space-5) 0">
    <h1>{{ $t('title') }}</h1>
    @foreach (['who', 'what', 'why', 'where', 'keep', 'rights', 'contact'] as $section)
        <h2>{{ $t($section.'_h') }}</h2>
        <p>{{ $t($section) }}</p>
    @endforeach
    <p class="rc-hint">{{ $t('updated') }}</p>
</main>
</body>
</html>
