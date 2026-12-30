@php
    $shopOn = is_plugin_active('ecommerce');
    $with = $shopOn ? EcommerceHelper::withProductEagerLoadingRelations() : [];
    $with[] = 'tags';
    $categories = $shopOn
        ? \Botble\Ecommerce\Models\ProductCategory::query()->wherePublished()
            ->where(fn ($q) => $q->where('parent_id', 0)->orWhereNull('parent_id'))
            ->with('slugable')->orderBy('order')->limit(12)->get()
        : collect();
    $deals = $shopOn ? get_products_on_sale(['take' => 12, 'with' => $with]) : collect();
    $featured = $shopOn ? get_featured_products(['take' => 12, 'with' => $with]) : collect();
    $latest = $shopOn ? get_products(['take' => 12, 'with' => $with, 'order_by' => ['ec_products.created_at' => 'DESC']]) : collect();
    $brands = $shopOn ? get_featured_brands(12) : collect();
    $posts = is_plugin_active('blog')
        ? \Botble\Blog\Models\Post::query()->wherePublished()->with('slugable')->latest()->limit(3)->get()
        : collect();


    $slides = [
        [
            'tone' => 'mint',
            'title' => __('Your medicines, delivered to your door'),
            'text' => __('Order from a licensed pharmacy. We check, pack and send it to you.'),
            'cta' => [__('Shop medicines'), $shopOn ? route('public.products') : '#'],
        ],
        [
            'tone' => 'sky',
            'title' => __('Send a photo, we do the rest'),
            'text' => __('Our pharmacist reads your prescription, confirms the price with you and prepares your order.'),
            'cta' => [__('Upload prescription'), route('public.rushcare.prescription')],
        ],
        [
            'tone' => 'sun',
            'title' => __('Vitamins, baby care and everyday health'),
            'text' => __('Everything for the home medicine cabinet, in one basket.'),
            'cta' => [__('See today’s deals'), '#deals'],
        ],
    ];
@endphp

{{-- HERO ------------------------------------------------------------- --}}
<section class="rc-hero" aria-roledescription="carousel" aria-label="{{ __('Highlights') }}" data-rc-carousel>
    <div class="container-xl rc-hero__wrap">
        <div class="rc-hero__track">
            @foreach ($slides as $i => $slide)
                <article class="rc-slide rc-slide--{{ $slide['tone'] }} @if ($i === 0) is-active @endif" aria-roledescription="slide" aria-label="{{ $i + 1 }} / {{ count($slides) }}" @if ($i !== 0) aria-hidden="true" @endif data-rc-slide>
                    <div class="rc-slide__copy">
                        @if ($i === 0)<h1 class="rc-slide__title">{{ $slide['title'] }}</h1>@else<h2 class="rc-slide__title">{{ $slide['title'] }}</h2>@endif
                        <p class="rc-slide__text">{{ $slide['text'] }}</p>
                        <div class="rc-slide__ctas">
                            <a class="rc-btn rc-btn--primary rc-btn--lg" href="{{ $slide['cta'][1] }}" @if ($i !== 0) tabindex="-1" @endif>{{ $slide['cta'][0] }}</a>
                            @if (rc_whatsapp_url())
                                <a class="rc-btn rc-btn--ghost rc-btn--lg" href="{{ rc_whatsapp_url(__('Hello Rush Care, I want to order medicines.')) }}" target="_blank" rel="noopener" @if ($i !== 0) tabindex="-1" @endif>{!! Theme::partial('icon', ['name' => 'chat', 'size' => 18]) !!} {{ __('Order on WhatsApp') }}</a>
                            @endif
                        </div>
                    </div>
                    <div class="rc-slide__art" aria-hidden="true">
                        <img src="{{ Theme::asset()->url('images/logo-mark.webp') }}" alt="" width="256" height="256" @if ($i !== 0) loading="lazy" @endif>
                    </div>
                </article>
            @endforeach
        </div>
        <div class="rc-hero__dots" role="tablist" aria-label="{{ __('Choose slide') }}">
            @foreach ($slides as $i => $slide)
                <button type="button" role="tab" aria-selected="{{ $i === 0 ? 'true' : 'false' }}" aria-label="{{ __('Slide :n', ['n' => $i + 1]) }}" data-rc-dot="{{ $i }}" @class(['is-active' => $i === 0])><span></span></button>
            @endforeach
        </div>
    </div>
</section>

{{-- QUICK ACTIONS ---------------------------------------------------- --}}
<section class="rc-quick" aria-label="{{ __('What do you need today?') }}">
    <div class="container-xl rc-quick__grid">
        <a class="rc-quick__tile" href="{{ $shopOn ? route('public.products') : '#' }}" data-rc-reveal>
            <span class="rc-quick__icon">{!! Theme::partial('icon', ['name' => 'pill', 'size' => 28]) !!}</span>
            <strong>{{ __('Order medicines') }}</strong><small>{{ __('Over-the-counter and prescription') }}</small>
        </a>
        <a class="rc-quick__tile rc-quick__tile--rx" href="{{ route('public.rushcare.prescription') }}" data-rc-reveal>
            <span class="rc-quick__icon">{!! Theme::partial('icon', ['name' => 'upload', 'size' => 28]) !!}</span>
            <strong>{{ __('Upload prescription') }}</strong><small>{{ __('A pharmacist checks it') }}</small>
        </a>
        <a class="rc-quick__tile" href="#deals" data-rc-reveal>
            <span class="rc-quick__icon">{!! Theme::partial('icon', ['name' => 'tag', 'size' => 28]) !!}</span>
            <strong>{{ __('Today’s deals') }}</strong><small>{{ __('Save on health essentials') }}</small>
        </a>
        <a class="rc-quick__tile" href="{{ $shopOn ? route('public.orders.tracking') : '#' }}" data-rc-reveal>
            <span class="rc-quick__icon">{!! Theme::partial('icon', ['name' => 'truck', 'size' => 28]) !!}</span>
            <strong>{{ __('Track your order') }}</strong><small>{{ __('See where your rider is') }}</small>
        </a>
    </div>
</section>

{{-- CATEGORIES ------------------------------------------------------- --}}
<section class="rc-section" aria-labelledby="rc-cats">
    <div class="container-xl">
        <div class="rc-section__head">
            <div>
                <h2 class="rc-h2" id="rc-cats">{{ __('Shop by category') }}</h2>
                <p class="rc-lede">{{ __('Find what you need in two taps') }}</p>
            </div>
        </div>
        @if ($categories->isNotEmpty())
            <div class="rc-cats">
                @foreach ($categories as $category)
                    <a class="rc-cat" href="{{ $category->url }}" data-rc-reveal style="--i: {{ $loop->index }}">
                        <span class="rc-cat__art">
                            @if ($category->image)
                                {!! RvMedia::image($category->image, $category->name, 'small', attributes: ['loading' => 'lazy']) !!}
                            @else
                                {!! Theme::partial('icon', ['name' => rc_category_icon($category->name), 'size' => 34]) !!}
                            @endif
                        </span>
                        <span class="rc-cat__name">{{ $category->name }}</span>
                    </a>
                @endforeach
            </div>
        @else
            <div class="rc-empty">
                <p>{{ rc_setup_hint(__('No categories yet. Add them in Admin → Ecommerce → Product categories, or run the store seeder.'), __('Our shelves are being stocked. Please check back soon.')) }}</p>
            </div>
        @endif
    </div>
</section>

{{-- DEALS ------------------------------------------------------------ --}}
<div id="deals"></div>
{!! Theme::partial('product-rail', [
    'id' => 'rc-deals',
    'title' => __('Deals of the day'),
    'lede' => __('Items on sale now'),
    'products' => $deals,
    'class' => 'rc-section--deals',
]) !!}

{{-- HOW DELIVERY WORKS ----------------------------------------------- --}}
<section class="rc-section rc-flow" aria-labelledby="rc-flow">
    <div class="container-xl">
        <div class="rc-section__head">
            <div>
                <h2 class="rc-h2" id="rc-flow">{{ __('From our shelf to your door') }}</h2>
                <p class="rc-lede">{{ __('Every order goes through a pharmacist before it leaves.') }}</p>
            </div>
            @if ($shopOn)
                <a class="rc-link" href="{{ route('public.orders.tracking') }}">{{ __('Track an order') }} {!! Theme::partial('icon', ['name' => 'chevron-right', 'size' => 16]) !!}</a>
            @endif
        </div>
        <ol class="rc-steps" data-rc-steps>
            <li class="rc-step"><span class="rc-step__icon">{!! Theme::partial('icon', ['name' => 'cart', 'size' => 26]) !!}</span><strong>{{ __('You order') }}</strong><span>{{ __('Add to cart or send a prescription') }}</span></li>
            <li class="rc-step"><span class="rc-step__icon">{!! Theme::partial('icon', ['name' => 'stethoscope', 'size' => 26]) !!}</span><strong>{{ __('Pharmacist checks') }}</strong><span>{{ __('Prescription and medicine confirmed') }}</span></li>
            <li class="rc-step"><span class="rc-step__icon">{!! Theme::partial('icon', ['name' => 'box', 'size' => 26]) !!}</span><strong>{{ __('Packed and sealed') }}</strong><span>{{ __('A rider brings it; you give them the code we text you') }}</span></li>
            <li class="rc-step"><span class="rc-step__icon">{!! Theme::partial('icon', ['name' => 'truck', 'size' => 26]) !!}</span><strong>{{ __('At your door') }}</strong><span>{{ __('Pay on delivery or before') }}</span></li>
        </ol>
    </div>
</section>

{!! Theme::partial('product-rail', [
    'id' => 'rc-featured',
    'title' => __('Featured products'),
    'products' => $featured,
]) !!}

{{-- PRESCRIPTION BAND ------------------------------------------------ --}}
<section class="rc-band" aria-labelledby="rc-band">
    <div class="container-xl rc-band__inner" data-rc-reveal>
        <div class="rc-band__icon" aria-hidden="true">{!! Theme::partial('icon', ['name' => 'rx', 'size' => 48]) !!}</div>
        <div class="rc-band__copy">
            <h2 class="rc-h2" id="rc-band">{{ __('Ordering with a prescription?') }}</h2>
            <p>{{ __('Send us a clear photo. A pharmacist calls you to confirm the medicines and the price before anything is charged.') }}</p>
        </div>
        <a class="rc-btn rc-btn--light rc-btn--lg" href="{{ route('public.rushcare.prescription') }}">{!! Theme::partial('icon', ['name' => 'upload', 'size' => 18]) !!} {{ __('Upload prescription') }}</a>
    </div>
</section>

{!! Theme::partial('product-rail', [
    'id' => 'rc-new',
    'title' => __('New in store'),
    'products' => $latest,
]) !!}

@if ($shopOn && $deals->isEmpty() && $featured->isEmpty() && $latest->isEmpty())
    <section class="rc-section">
        <div class="container-xl rc-empty">
            <p>{{ rc_setup_hint(__('No products yet. Add products in Admin → Ecommerce → Products, or run the store seeder to load a demo catalogue.'), __('Our shelves are being stocked. Please check back soon.')) }}</p>
        </div>
    </section>
@endif

@if ($brands->isNotEmpty())
    <section class="rc-section" aria-labelledby="rc-brands">
        <div class="container-xl">
            <h2 class="rc-h2" id="rc-brands">{{ __('Brands we stock') }}</h2>
            <div class="rc-brands">
                @foreach ($brands as $brand)
                    <a class="rc-brand" href="{{ $brand->url }}">
                        @if ($brand->logo)
                            {!! RvMedia::image($brand->logo, $brand->name, 'small', attributes: ['loading' => 'lazy']) !!}
                        @else
                            {{ $brand->name }}
                        @endif
                    </a>
                @endforeach
            </div>
        </div>
    </section>
@endif

@if ($posts->isNotEmpty())
    <section class="rc-section" aria-labelledby="rc-blog">
        <div class="container-xl">
            <div class="rc-section__head">
                <h2 class="rc-h2" id="rc-blog">{{ __('Health tips from our pharmacists') }}</h2>
                <a class="rc-link" href="{{ route('public.rushcare.blog') }}">{{ __('All articles') }} {!! Theme::partial('icon', ['name' => 'chevron-right', 'size' => 16]) !!}</a>
            </div>
            <div class="rc-posts">
                @foreach ($posts as $post)
                    {!! Theme::partial('post-card', ['post' => $post]) !!}
                @endforeach
            </div>
        </div>
    </section>
@endif

{{-- FAQ ------------------------------------------------------------- --}}
<section class="rc-section" aria-labelledby="rc-faq">
    <div class="container-xl rc-faq">
        <h2 class="rc-h2" id="rc-faq">{{ __('Questions people ask') }}</h2>
        <div class="rc-faq__list">
            <details data-rc-reveal><summary>{{ __('How do I order prescription medicines?') }}</summary><p>{{ __('Upload a photo of your prescription or add the items to your cart. A pharmacist checks the prescription before we dispatch. We never send prescription-only medicines without one.') }}</p></details>
            <details data-rc-reveal><summary>{{ __('Where do you deliver and how much does it cost?') }}</summary><p>{{ __('See the delivery page for areas and fees. The fee for your address shows at checkout before you pay.') }}</p></details>
            <details data-rc-reveal><summary>{{ __('How can I pay?') }}</summary><p>{{ __('Use the payment options shown at checkout. Cash on delivery is available where the checkout offers it.') }}</p></details>
            <details data-rc-reveal><summary>{{ __('How do I follow my order?') }}</summary><p>{{ __('Use Track order with your order number and email or phone. You also see every step in My account → Orders.') }}</p></details>
        </div>
    </div>
</section>
