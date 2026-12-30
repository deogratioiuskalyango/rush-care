@php
    $shopOn = is_plugin_active('ecommerce');
    $footerPages = \Botble\Page\Models\Page::query()
        ->wherePublished()
        ->orderBy('name')
        ->limit(10)
        ->get(['id', 'name']);
    $footerCategories = $shopOn
        ? \Botble\Ecommerce\Models\ProductCategory::query()->wherePublished()
            ->where(fn ($q) => $q->where('parent_id', 0)->orWhereNull('parent_id'))
            ->orderBy('order')->limit(8)->get()
        : collect();
    $cartCount = $shopOn ? Cart::instance('cart')->count() : 0;
@endphp

    <section class="rc-assure" aria-label="{{ __('Why shop with us') }}">
        <div class="container-xl rc-assure__grid">
            <div class="rc-assure__item" data-rc-reveal>
                {!! Theme::partial('icon', ['name' => 'shield', 'size' => 28]) !!}
                <div><strong>{{ __('Genuine medicines') }}</strong><span>{{ __('Bought from licensed suppliers, checked by our pharmacist') }}</span></div>
            </div>
            <div class="rc-assure__item" data-rc-reveal>
                {!! Theme::partial('icon', ['name' => 'rx', 'size' => 28]) !!}
                <div><strong>{{ __('Prescriptions checked') }}</strong><span>{{ __('A pharmacist reviews every prescription before we dispatch') }}</span></div>
            </div>
            <div class="rc-assure__item" data-rc-reveal>
                {!! Theme::partial('icon', ['name' => 'truck', 'size' => 28]) !!}
                <div><strong>{{ __('Delivered to your door') }}</strong><span>{{ rc_store('delivery_area') ?: __('See delivery areas') }}</span></div>
            </div>
            <div class="rc-assure__item" data-rc-reveal>
                {!! Theme::partial('icon', ['name' => 'cash', 'size' => 28]) !!}
                <div><strong>{{ __('Pay your way') }}</strong><span>{{ __('Mobile money, card or cash on delivery') }}</span></div>
            </div>
        </div>
    </section>

    <footer class="rc-footer">
        <div class="container-xl rc-footer__grid">
            <div class="rc-footer__brand">
                <a class="rc-logo rc-logo--light" href="{{ BaseHelper::getHomepageUrl() }}">
                    <img class="rc-logo__markimg" src="{{ Theme::asset()->url('images/logo-mark.webp') }}" alt="" width="40" height="40">
                    <span class="rc-logo__word">Rush <b>Care</b></span>
                </a>
                <p>{{ __('Your neighbourhood pharmacy, online. Order medicines and health products and we bring them to you.') }}</p>
                <ul class="rc-footer__contact">
                    @if (rc_store('address'))<li>{!! Theme::partial('icon', ['name' => 'pin', 'size' => 16]) !!} {{ rc_store('address') }}</li>@endif
                    @if (rc_store('phone'))<li>{!! Theme::partial('icon', ['name' => 'phone', 'size' => 16]) !!} <a href="tel:{{ preg_replace('/[^\d+]/', '', rc_store('phone')) }}">{{ rc_store('phone') }}</a></li>@endif
                    @if (rc_store('email'))<li>{!! Theme::partial('icon', ['name' => 'chat', 'size' => 16]) !!} <a href="mailto:{{ rc_store('email') }}">{{ rc_store('email') }}</a></li>@endif
                    @if (rc_store('hours'))<li>{!! Theme::partial('icon', ['name' => 'clock', 'size' => 16]) !!} {{ rc_store('hours') }}</li>@endif
                </ul>
            </div>

            <div>
                <h2 class="rc-footer__h">{{ __('Shop') }}</h2>
                <ul>
                    @foreach ($footerCategories as $category)
                        <li><a href="{{ $category->url }}">{{ $category->name }}</a></li>
                    @endforeach
                    @if ($shopOn)<li><a href="{{ route('public.products') }}">{{ __('All products') }}</a></li>@endif
                    <li><a href="{{ route('public.rushcare.prescription') }}">{{ __('Upload prescription') }}</a></li>
                </ul>
            </div>

            <div>
                <h2 class="rc-footer__h">{{ __('Help') }}</h2>
                <ul>
                    @if ($shopOn)
                        <li><a href="{{ route('public.orders.tracking') }}">{{ __('Track your order') }}</a></li>
                        <li><a href="{{ route('customer.overview') }}">{{ __('My account') }}</a></li>
                    @endif
                    <li><a href="{{ route('public.rushcare.delivery') }}">{{ __('Delivery areas and fees') }}</a></li>
                    <li><a href="{{ route('public.rushcare.contact') }}">{{ __('Contact us') }}</a></li>
                    @if (rc_whatsapp_url())
                        <li><a href="{{ rc_whatsapp_url(__('Hello Rush Care, I have a question for the pharmacist.')) }}" target="_blank" rel="noopener">{{ __('Ask a pharmacist on WhatsApp') }}</a></li>
                    @endif
                </ul>
            </div>

            <div>
                <h2 class="rc-footer__h">{{ __('Company') }}</h2>
                <ul>
                    @foreach ($footerPages as $page)
                        <li><a href="{{ $page->url }}">{{ $page->name }}</a></li>
                    @endforeach
                    @if (is_plugin_active('blog'))<li><a href="{{ route('public.rushcare.blog') }}">{{ __('Health blog') }}</a></li>@endif
                    @if (is_plugin_active('career'))<li><a href="{{ route('public.careers') }}">{{ __('Careers') }}</a></li>@endif
                </ul>
            </div>
        </div>

        <div class="container-xl rc-footer__legal">
            <p>
                © {{ date('Y') }} {{ rc_store('name') }}
                @if (rc_store('licence')) · {{ __('Pharmacy licence: :no', ['no' => rc_store('licence')]) }} @endif
                @if (rc_store('pharmacist')) · {{ __('Pharmacist in charge: :name', ['name' => rc_store('pharmacist')]) }} @endif
                @if (rc_store('psu_reg')) · {{ __('PSU reg. no. :no', ['no' => rc_store('psu_reg')]) }} @endif
            </p>
            <p class="rc-footer__note">{{ __('Information on this site does not replace advice from a doctor or pharmacist. Prescription-only medicines are dispensed only against a valid prescription.') }}</p>
            <p class="rc-footer__note"><a href="https://contra.com/deogratious_j_khvfa2qr" target="_blank" rel="noopener nofollow">{{ __('Built by :name', ['name' => 'Deogratious KJ']) }}</a></p>
        </div>
    </footer>

    {{-- Phone tab bar, like a shopping app --}}
    <nav class="rc-tabbar" aria-label="{{ __('Quick links') }}">
        <a href="{{ BaseHelper::getHomepageUrl() }}" @class(['is-active' => request()->is('/')])>{!! Theme::partial('icon', ['name' => 'home']) !!}<span>{{ __('Home') }}</span></a>
        <button type="button" data-rc-drawer-open aria-controls="rc-drawer">{!! Theme::partial('icon', ['name' => 'menu']) !!}<span>{{ __('Menu') }}</span></button>
        <a href="{{ route('public.rushcare.prescription') }}" class="rc-tabbar__rx">{!! Theme::partial('icon', ['name' => 'rx']) !!}<span>{{ __('Prescription') }}</span></a>
        @if ($shopOn)
            <a href="{{ route('public.cart') }}" @class(['is-active' => request()->is('cart')])><span class="rc-cart-icon">{!! Theme::partial('icon', ['name' => 'cart']) !!}<span class="rc-cart-count" data-bb-value="cart-count">{{ $cartCount }}</span></span><span>{{ __('Cart') }}</span></a>
            <a href="{{ route('customer.overview') }}" @class(['is-active' => request()->is('customer/*')])>{!! Theme::partial('icon', ['name' => 'user']) !!}<span>{{ __('Account') }}</span></a>
        @endif
    </nav>

    @if (rc_whatsapp_url())
        <a class="rc-wa-fab" href="{{ rc_whatsapp_url(__('Hello Rush Care, I need help.')) }}" target="_blank" rel="noopener" aria-label="{{ __('Chat with a pharmacist on WhatsApp') }}">
            {!! Theme::partial('icon', ['name' => 'chat', 'size' => 26]) !!}
        </a>
    @endif

    <div class="rc-toast" role="status" aria-live="polite" data-rc-toast hidden></div>

    {!! Theme::footer() !!}
</body>
</html>
