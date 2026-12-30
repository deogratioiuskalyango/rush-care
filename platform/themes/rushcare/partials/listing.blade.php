{{--
    One layout for every product list: all products, category, search, brand, tag.
    Params: $title, $lede (optional), $products (paginator), $current (category id, optional).
--}}
@php
    $categories = \Botble\Ecommerce\Models\ProductCategory::query()->wherePublished()
        ->where(fn ($q) => $q->where('parent_id', 0)->orWhereNull('parent_id'))
        ->with('slugable')->orderBy('order')->get();
    $total = $products instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator ? $products->total() : $products->count();
    $sorts = EcommerceHelper::getSortParams();
    $sort = request()->query('sort-by', 'default_sorting');
@endphp

<section class="rc-listing">
    <div class="container-xl">
        <header class="rc-listing__head">
            <div>
                <h1 class="rc-h1">{{ $title }}</h1>
                <p class="rc-lede">
                    {{ trans_choice(':count product|:count products', $total, ['count' => $total]) }}@isset($lede) · {{ $lede }}@endisset
                </p>
            </div>
            @if ($total > 1)
                <form class="rc-sort" method="GET" action="{{ url()->current() }}">
                    @foreach (request()->except(['sort-by', 'page']) as $key => $value)
                        @if (is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
                    @endforeach
                    <label for="rc-sort">{{ __('Sort') }}</label>
                    <select id="rc-sort" name="sort-by" onchange="this.form.submit()">
                        @foreach ($sorts as $key => $label)
                            <option value="{{ $key }}" @selected($sort === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <noscript><button class="rc-btn rc-btn--ghost" type="submit">{{ __('Apply') }}</button></noscript>
                </form>
            @endif
        </header>

        @if ($categories->isNotEmpty())
            <nav class="rc-chips" aria-label="{{ __('Categories') }}">
                <a href="{{ route('public.products') }}" @class(['rc-chip', 'is-active' => empty($current) && request()->routeIs('public.products')]) @if (empty($current) && request()->routeIs('public.products')) aria-current="page" @endif>{{ __('All') }}</a>
                @foreach ($categories as $category)
                    <a href="{{ $category->url }}" @class(['rc-chip', 'is-active' => ($current ?? null) === $category->getKey()]) @if (($current ?? null) === $category->getKey()) aria-current="page" @endif>{{ $category->name }}</a>
                @endforeach
            </nav>
        @endif

        @if ($products->isNotEmpty())
            <div class="rc-grid">
                @foreach ($products as $product)
                    @include(EcommerceHelper::viewPath('includes.product-item'), ['product' => $product])
                @endforeach
            </div>

            @if ($products instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $products->hasPages())
                <nav class="rc-pager" aria-label="{{ __('Pages') }}">{!! $products->withQueryString()->links() !!}</nav>
            @endif
        @else
            <div class="rc-empty">
                <p><strong>{{ __('Nothing here yet.') }}</strong></p>
                <p>{{ __('Try another search word or browse all products. Can\'t find a medicine? Send us your prescription and a pharmacist will check if we can get it.') }}</p>
                <p class="rc-empty__actions">
                    <a class="rc-btn rc-btn--primary" href="{{ route('public.products') }}">{{ __('Browse all products') }}</a>
                    <a class="rc-btn rc-btn--ghost" href="{{ route('public.rushcare.prescription') }}">{{ __('Upload prescription') }}</a>
                </p>
            </div>
        @endif
    </div>
</section>

@include(EcommerceHelper::viewPath('includes.quick-shop-modal'))
@include(EcommerceHelper::viewPath('includes.quick-view-modal'))
