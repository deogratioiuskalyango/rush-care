@php($t = fn ($k, $r = []) => trans('plugins/rush-care::owner.signup.'.$k, $r))
@php($f = fn ($k) => trans('plugins/rush-care::owner.signup.fields.'.$k))
@php($field = fn (string $name) => $errors->has($name) ? 'aria-invalid=true aria-describedby='.$name.'-error' : '')
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0F1E45">
    <title>{{ $t('title') }} · Rush Care</title>
    <link rel="icon" href="/favicon.ico" sizes="48x48">
    <link rel="icon" type="image/png" href="/favicon-32.png" sizes="32x32">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <style>{!! file_get_contents(plugin_path('rush-care/resources/css/tokens.css')) !!}{!! file_get_contents(plugin_path('rush-care/resources/css/counter.css')) !!}</style>
</head>
<body>
<div class="rc-signup">
<aside class="rc-signup__aside">
    <img src="/brand/logo-light.png" alt="Rush Care" width="146" height="36">
    <p class="rc-signup__promise">{{ $t('promise') }}</p>
    <ul class="rc-signup__list">
        @foreach (trans('plugins/rush-care::owner.signup.points') as $point)
            <li><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg><span>{{ $point }}</span></li>
        @endforeach
    </ul>
</aside>
<main class="rc-signup__form">
    <h1>{{ $t('title') }}</h1>
    <p class="rc-muted">{{ $t('intro') }}</p>

    <form method="post" action="{{ route('rush-care.signup.store') }}" novalidate>
        @csrf
        @php($ref = old('ref', request()->query('ref')))
        @if (is_string($ref) && preg_match('/^[A-Za-z0-9]{1,12}$/', $ref))<input type="hidden" name="ref" value="{{ $ref }}">@endif
        <fieldset class="rc-fieldset">
            <legend>{{ $t('you') }}</legend>
            <label class="rc-field">
                <span>{{ $f('name') }}</span>
                <input name="name" class="rc-input" value="{{ old('name') }}" maxlength="120" autocomplete="name" required {{ $field('name') }}>
                @error('name')<div class="rc-error" id="name-error">{{ $message }}</div>@enderror
            </label>
            <label class="rc-field">
                <span>{{ $f('email') }}</span>
                <input name="email" type="email" class="rc-input" value="{{ old('email') }}" maxlength="120" autocomplete="email" inputmode="email" required {{ $field('email') }}>
                @error('email')<div class="rc-error" id="email-error">{{ $message }}</div>@enderror
            </label>
            <label class="rc-field">
                <span>{{ $f('password') }}</span>
                <input name="password" type="password" class="rc-input" autocomplete="new-password" minlength="8" required {{ $field('password') }}>
                <small>{{ $t('password_hint') }}</small>
                @error('password')<div class="rc-error" id="password-error">{{ $message }}</div>@enderror
            </label>
            <label class="rc-field">
                <span>{{ $f('password_confirmation') }}</span>
                <input name="password_confirmation" type="password" class="rc-input" autocomplete="new-password" required>
            </label>
        </fieldset>

        <fieldset class="rc-fieldset">
            <legend>{{ $t('shop') }}</legend>
            <label class="rc-field">
                <span>{{ $f('shop_name') }}</span>
                <input name="shop_name" class="rc-input" value="{{ old('shop_name') }}" maxlength="160" autocomplete="organization" required {{ $field('shop_name') }}>
                @error('shop_name')<div class="rc-error" id="shop_name-error">{{ $message }}</div>@enderror
            </label>
            <div class="rc-field" role="radiogroup" aria-labelledby="outlet-label" {{ $field('outlet_type') }}>
                <span id="outlet-label">{{ $f('outlet_type') }}</span>
                @foreach (trans('plugins/rush-care::owner.signup.outlet_types') as $value => $label)
                    <label class="rc-choice">
                        <input type="radio" name="outlet_type" value="{{ $value }}" @checked(old('outlet_type', 'drug_shop') === $value) required>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
                @error('outlet_type')<div class="rc-error" id="outlet_type-error">{{ $message }}</div>@enderror
            </div>
            <div class="rc-grid-2">
                <label class="rc-field">
                    <span>{{ $f('district') }}</span>
                    <input name="district" class="rc-input" value="{{ old('district') }}" maxlength="80" autocomplete="address-level2" required {{ $field('district') }}>
                    <small>{{ $t('district_hint') }}</small>
                    @error('district')<div class="rc-error" id="district-error">{{ $message }}</div>@enderror
                </label>
                <label class="rc-field">
                    <span>{{ $f('closing_time') }}</span>
                    <input name="closing_time" type="time" class="rc-input" value="{{ old('closing_time', '20:00') }}" required {{ $field('closing_time') }}>
                    <small>{{ $t('closing_hint') }}</small>
                    @error('closing_time')<div class="rc-error" id="closing_time-error">{{ $message }}</div>@enderror
                </label>
            </div>
            <label class="rc-field">
                <span>{{ $f('nda_licence_no') }}</span>
                <input name="nda_licence_no" class="rc-input" value="{{ old('nda_licence_no') }}" maxlength="64" autocapitalize="characters" autocomplete="off" {{ $field('nda_licence_no') }}>
                <small>{{ $t('licence_hint') }}</small>
                @error('nda_licence_no')<div class="rc-error" id="nda_licence_no-error">{{ $message }}</div>@enderror
            </label>
        </fieldset>

        <label class="rc-choice">
            <input type="checkbox" name="consent" value="1" @checked(old('consent')) required {{ $field('consent') }}>
            <span>{{ $t('consent') }}</span>
        </label>
        @error('consent')<div class="rc-error" id="consent-error">{{ $message }}</div>@enderror

        @if (is_plugin_active('captcha'))
            @if (\Botble\Captcha\Facades\Captcha::reCaptchaEnabled())
                <div class="rc-field">{!! \Botble\Captcha\Facades\Captcha::display() !!}</div>
            @endif
            @if (\Botble\Captcha\Facades\Captcha::mathCaptchaEnabled())
                <label class="rc-field">
                    <span>{{ app('math-captcha')->label() }}</span>
                    {!! app('math-captcha')->input(['class' => 'rc-input', 'id' => 'math-captcha']) !!}
                    @error('math-captcha')<div class="rc-error">{{ $message }}</div>@enderror
                </label>
            @endif
        @endif

        <button type="submit" class="rc-btn rc-signup__submit">{{ $t('submit') }}</button>
    </form>
    <p class="rc-muted rc-signup__foot">{{ $t('have_account') }} <a href="{{ route('access.login') }}">{{ $t('sign_in') }}</a></p>
</main>
</div>
</body>
</html>
