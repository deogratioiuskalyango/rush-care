{{-- Self-contained on purpose: this shows when something is broken (often the database),
     so it must not load the theme header, which queries the database. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('Something went wrong on our side') }} · Rush Care</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; font: 16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #0F1E3D; background: #F4F7FC; }
        main { max-width: 460px; text-align: center; }
        img { width: 180px; height: auto; margin-bottom: 24px; }
        p.code { margin: 0; font-size: 64px; font-weight: 800; line-height: 1; color: #1B4FD8; }
        h1 { font-size: 24px; margin: 12px 0 8px; }
        p { color: #475569; margin: 0 0 24px; }
        a { display: inline-block; min-height: 44px; line-height: 44px; padding: 0 22px; border-radius: 999px; background: #1B4FD8; color: #fff; font-weight: 600; text-decoration: none; }
        a:hover { background: #1E3A8A; }
        a:focus-visible { outline: 3px solid #1E3A8A; outline-offset: 2px; }
    </style>
</head>
<body>
<main>
    <img src="{{ asset('themes/rushcare/images/logo.webp') }}" alt="Rush Care" width="180" height="45">
    <p class="code" aria-hidden="true">500</p>
    <h1>{{ __('Something went wrong on our side') }}</h1>
    <p>{{ __('Please try again in a minute. If it keeps happening, call or WhatsApp the pharmacy.') }}</p>
    <a href="{{ url('/') }}">{{ __('Try the homepage') }}</a>
</main>
</body>
</html>
