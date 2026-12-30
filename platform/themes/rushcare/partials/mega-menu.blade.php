{{--
    Desktop mega menu: one panel per top-level category, opened from the category bar.
    Phones use the drawer instead. Data is cached for 10 minutes as plain arrays.
--}}
@php
    $megaPanels = \Illuminate\Support\Facades\Cache::remember('rc_mega_menu_' . app()->getLocale(), 600, function () use ($navCategories) {
        return $navCategories->map(function ($category) {
            $products = $category->products()
                ->wherePublished()
                ->where('is_variation', false)
                ->orderByDesc('is_featured')
                ->orderBy('name')
                ->take(5)
                ->get();

            return [
                'id' => $category->getKey(),
                'name' => $category->name,
                'url' => $category->url,
                'description' => \Illuminate\Support\Str::limit(strip_tags((string) $category->description), 140),
                'count' => $category->products()->wherePublished()->where('is_variation', false)->count(),
                'children' => $category->children()->wherePublished()->orderBy('order')->get()
                    ->map(fn ($child) => ['name' => $child->name, 'url' => $child->url])->all(),
                'products' => $products->map(fn ($product) => [
                    'name' => $product->name,
                    'url' => $product->url,
                    'price' => format_price($product->front_sale_price_with_taxes),
                ])->all(),
            ];
        })->all();
    });
@endphp

@if (! empty($megaPanels))
    <div class="rc-mega" data-rc-mega-root hidden>
        <div class="container-xl">
            @foreach ($megaPanels as $panel)
                <section class="rc-mega__panel" id="rc-mega-{{ $panel['id'] }}" data-rc-mega-panel="{{ $panel['id'] }}" aria-label="{{ $panel['name'] }}" hidden>
                    <div class="rc-mega__lead">
                        <a class="rc-mega__title" href="{{ $panel['url'] }}">{{ $panel['name'] }}</a>
                        @if ($panel['description'])
                            <p class="rc-mega__desc">{{ $panel['description'] }}</p>
                        @endif
                        <a class="rc-mega__all" href="{{ $panel['url'] }}">
                            {{ trans_choice(':count product|:count products', $panel['count'], ['count' => $panel['count']]) }} · {{ __('Shop all') }}
                            {!! Theme::partial('icon', ['name' => 'chevron-right', 'size' => 16]) !!}
                        </a>
                        @if ($panel['children'])
                            <ul class="rc-mega__children">
                                @foreach ($panel['children'] as $child)
                                    <li><a href="{{ $child['url'] }}">{{ $child['name'] }}</a></li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    <div class="rc-mega__col">
                        <p class="rc-mega__label">{{ __('Popular') }}</p>
                        @if ($panel['products'])
                            <ul class="rc-mega__list">
                                @foreach ($panel['products'] as $product)
                                    <li><a href="{{ $product['url'] }}"><span>{{ $product['name'] }}</span><span class="rc-mega__price">{{ $product['price'] }}</span></a></li>
                                @endforeach
                            </ul>
                        @else
                            <p class="rc-muted">{{ __('New stock is on the way. Ask us on WhatsApp if you need something now.') }}</p>
                        @endif
                    </div>

                    <div class="rc-mega__col">
                        <p class="rc-mega__label">{{ __('Need help?') }}</p>
                        <ul class="rc-mega__list rc-mega__list--help">
                            <li><a href="{{ route('public.rushcare.prescription') }}">{!! Theme::partial('icon', ['name' => 'rx', 'size' => 18]) !!} {{ __('Upload a prescription') }}</a></li>
                            <li><a href="{{ route('public.rushcare.delivery') }}">{!! Theme::partial('icon', ['name' => 'truck', 'size' => 18]) !!} {{ __('Delivery areas and fees') }}</a></li>
                            <li><a href="{{ route('public.orders.tracking') }}">{!! Theme::partial('icon', ['name' => 'box', 'size' => 18]) !!} {{ __('Track an order') }}</a></li>
                            @if (rc_whatsapp_url())
                                <li><a href="{{ rc_whatsapp_url(__('Hello Rush Care, I have a question about :name.', ['name' => $panel['name']])) }}" target="_blank" rel="noopener">{!! Theme::partial('icon', ['name' => 'chat', 'size' => 18]) !!} {{ __('Ask a pharmacist') }}</a></li>
                            @endif
                        </ul>
                    </div>
                </section>
            @endforeach
        </div>
    </div>
@endif
