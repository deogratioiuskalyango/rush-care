@php
    // Laravel renders error views on their own (no theme layout), so this page prints
    // the theme's assets, header and footer itself.
    SeoHelper::setTitle(__('Page not found'));
    Theme::fireEventGlobalAssets();
@endphp
{!! Theme::partial('header') !!}
<main id="main" class="rc-main">
    <section class="rc-error">
        <div class="container-xl">
            <p class="rc-error__code" aria-hidden="true">404</p>
            <h1 class="rc-h1">{{ __('We can’t find that page') }}</h1>
            <p class="rc-lede">{{ __('The link may be old, or the item is no longer sold. Search the shop or go back to the homepage.') }}</p>
            <div class="rc-error__ctas">
                <a class="rc-btn rc-btn--primary rc-btn--lg" href="{{ BaseHelper::getHomepageUrl() }}">{{ __('Back to the shop') }}</a>
                @if (is_plugin_active('ecommerce'))
                    <a class="rc-btn rc-btn--ghost rc-btn--lg" href="{{ route('public.products') }}">{{ __('Browse products') }}</a>
                @endif
            </div>
        </div>
    </section>
</main>
{!! Theme::partial('footer') !!}
