{{-- A horizontal, swipeable row of product cards with prev/next buttons. --}}
@if (isset($products) && $products->isNotEmpty())
    <section class="rc-section {{ $class ?? '' }}" aria-labelledby="{{ $id }}">
        <div class="container-xl">
            <div class="rc-section__head">
                <div>
                    <h2 class="rc-h2" id="{{ $id }}">{{ $title }}</h2>
                    @isset($lede)<p class="rc-lede">{{ $lede }}</p>@endisset
                </div>
                <div class="rc-section__tools">
                    {!! $extra ?? '' !!}
                    <a class="rc-link" href="{{ $more ?? route('public.products') }}">{{ __('See all') }} {!! Theme::partial('icon', ['name' => 'chevron-right', 'size' => 16]) !!}</a>
                    <button class="rc-iconbtn rc-iconbtn--ring" type="button" data-rc-rail-prev aria-label="{{ __('Previous') }}">{!! Theme::partial('icon', ['name' => 'chevron-left', 'size' => 18]) !!}</button>
                    <button class="rc-iconbtn rc-iconbtn--ring" type="button" data-rc-rail-next aria-label="{{ __('Next') }}">{!! Theme::partial('icon', ['name' => 'chevron-right', 'size' => 18]) !!}</button>
                </div>
            </div>
            <div class="rc-rail" data-rc-rail>
                @foreach ($products as $product)
                    @include(EcommerceHelper::viewPath('includes.product-item'), ['product' => $product])
                @endforeach
            </div>
        </div>
    </section>
@endif
