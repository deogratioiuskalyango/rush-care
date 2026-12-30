@php
    $isConfigurable = $product->has_variation;
    $needsRx = rc_requires_prescription($product);
    $price = (float) $product->front_sale_price_with_taxes;
    $was = (float) $product->price_with_taxes;
    $off = $was > 0 && $price < $was ? (int) floor((($was - $price) / $was) * 100) : 0;
    $outOfStock = method_exists($product, 'isOutOfStock') && $product->isOutOfStock();
@endphp

<article class="rc-card bb-product-item">
    <a class="rc-card__media" href="{{ $product->url }}" tabindex="-1" aria-hidden="true">
        @if ($product->image)
            {!! RvMedia::image($product->image, $product->name, 'product-thumb', attributes: ['class' => 'rc-card__img', 'loading' => 'lazy']) !!}
        @else
            <span class="rc-card__placeholder">{!! Theme::partial('icon', ['name' => 'capsule', 'size' => 40]) !!}</span>
        @endif
        <span class="rc-card__badges">
            @if ($off >= 1)
                <span class="rc-badge rc-badge--deal">{{ __(':pct% off', ['pct' => $off]) }}</span>
            @endif
            @if ($needsRx)
                <span class="rc-badge rc-badge--rx">{!! Theme::partial('icon', ['name' => 'rx', 'size' => 13]) !!} {{ __('Prescription needed') }}</span>
            @endif
        </span>
    </a>

    <div class="rc-card__body">
        @if ($product->brand?->name)
            <p class="rc-card__brand">{{ $product->brand->name }}</p>
        @endif
        <h3 class="rc-card__name"><a href="{{ $product->url }}" title="{{ $product->name }}">{{ $product->name }}</a></h3>

        @if (EcommerceHelper::isReviewEnabled() && $product->reviews_count > 0)
            <div class="rc-card__rating">@include(EcommerceHelper::viewPath('includes.rating'))</div>
        @endif

        <div class="rc-card__price">
            <strong class="rc-num">{{ format_price($price) }}</strong>
            @if ($off >= 1)
                <del class="rc-num">{{ format_price($was) }}</del>
            @endif
        </div>

        @if ($outOfStock)
            <p class="rc-card__stock is-out">{{ __('Out of stock') }}</p>
        @endif

        @if (EcommerceHelper::isCartEnabled() && ! $outOfStock)
            <button
                type="button"
                class="rc-btn rc-btn--add"
                @if ($isConfigurable)
                    data-url="{{ route('public.ajax.quick-shop', $product->slug) }}"
                    {!! EcommerceHelper::jsAttributes('quick-shop', $product) !!}
                @else
                    data-url="{{ route('public.cart.add-to-cart') }}"
                    data-id="{{ $product->original_product->id }}"
                    {!! EcommerceHelper::jsAttributes('add-to-cart', $product) !!}
                @endif
            >
                {!! Theme::partial('icon', ['name' => 'cart', 'size' => 18]) !!}
                <span>{{ $isConfigurable ? __('Choose options') : __('Add to cart') }}</span>
            </button>
        @endif
    </div>
</article>
