@extends('plugins/rush-care::counter.layout')
@php($t = fn ($k, $r = []) => trans('plugins/rush-care::counter.'.$k, $r))
@php($ugx = fn (int $v) => \Botble\RushCare\Domain\Money::format($v))
@section('title', $t('products.title'))
@section('content')
<main class="rc-main rc-medium">
    @if (session('status'))<div class="rc-alert rc-alert--ok" role="status">{{ session('status') }}</div>@endif
    @error('form')<div class="rc-alert rc-alert--danger" role="alert">{{ $message }}</div>@enderror
    @if ($errors->any() && ! $errors->has('form'))<div class="rc-alert rc-alert--danger" role="alert">{{ $errors->first() }}</div>@endif

    <div class="rc-page-head">
        <span class="rc-muted">{{ trans_choice('plugins/rush-care::counter.products.count', $items->count(), ['n' => $items->count()]) }}</span>
        <span class="rc-stack" style="grid-auto-flow: column">
            <a class="rc-btn rc-btn--secondary rc-btn--inline rc-btn--sm" href="{{ route('rush-care.counter.import') }}">{{ $t('products.import') }}</a>
            <a class="rc-btn rc-btn--inline rc-btn--sm" href="#rc-add">{{ $t('products.add') }}</a>
        </span>
    </div>

    @if ($items->isEmpty())
        <div class="rc-panel rc-empty"><p>{{ $t('products.empty') }}</p></div>
    @else
        <ul class="rc-list">
            @foreach ($items as $item)
                <li class="rc-item">
                    <a href="{{ route('rush-care.counter.product', $item->id) }}" class="rc-item__head" style="color: inherit; text-decoration: none">
                        <span class="rc-item__name">{{ $item->displayName() }}</span>
                        <span class="rc-item__qty rc-num">{{ $ugx($item->price_per_base_unit_ugx) }}</span>
                    </a>
                    <div class="rc-item__meta">
                        <span>{{ $t('products.per', ['unit' => $item->product->base_unit ?? $t('sell.unit')]) }}</span>
                        @foreach ($item->pack_prices ?? [] as $pack => $price)<span class="rc-num">{{ $pack }} {{ $ugx((int) $price) }}</span>@endforeach
                        @if ($item->reorder_level > 0)<span>{{ $t('products.reorder_at', ['n' => number_format($item->reorder_level)]) }}</span>@endif
                        @unless ($item->active)@include('plugins/rush-care::counter._badge', ['tone' => 'warn', 'text' => $t('products.hidden')])@endunless
                        @if ($item->product === null)@include('plugins/rush-care::counter._badge', ['tone' => 'info', 'text' => $t('products.shop_only')])@endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    <h2 id="rc-add" style="margin: var(--rc-space-6) 0 var(--rc-space-3)">{{ $t('products.add') }}</h2>
    <form method="post" action="{{ route('rush-care.counter.products.store') }}" class="rc-panel">
        @csrf
        <input type="hidden" name="kind" value="master">
        <h3 style="margin-top: 0">{{ $t('products.from_master') }}</h3>
        <label class="rc-field">
            <span>{{ $t('stock_in.product') }}</span>
            <select name="product_id" class="rc-input" required>
                <option value="">{{ $t('stock_in.choose') }}</option>
                @foreach ($master as $p)
                    <option value="{{ $p['id'] }}" @disabled($p['blocked']) @selected(old('product_id') === $p['id'])>{{ $p['name'] }}{{ $p['blocked'] ? ' — '.$t('badges.'.($p['blocked'] === 'unclassified' ? 'unclassified' : 'pharmacy_only')) : '' }}</option>
                @endforeach
            </select>
            <small>{{ $t('products.master_hint') }}</small>
        </label>
        <div class="rc-grid-2">
            <label class="rc-field"><span>{{ $t('products.price') }}</span><input name="price" type="number" inputmode="numeric" min="1" step="1" class="rc-input rc-num" required value="{{ old('kind') === 'master' ? old('price') : '' }}"></label>
            <label class="rc-field"><span>{{ $t('products.reorder') }}</span><input name="reorder_level" type="number" inputmode="numeric" min="0" step="1" class="rc-input rc-num" value="{{ old('kind') === 'master' ? old('reorder_level') : '' }}"></label>
        </div>
        <button class="rc-btn" type="submit">{{ $t('products.add_master') }}</button>
    </form>

    <form method="post" action="{{ route('rush-care.counter.products.store') }}" class="rc-panel">
        @csrf
        <input type="hidden" name="kind" value="local">
        <h3 style="margin-top: 0">{{ $t('products.local') }}</h3>
        <label class="rc-field"><span>{{ $t('products.local_name') }}</span><input name="local_name" class="rc-input" maxlength="200" required value="{{ old('local_name') }}" placeholder="{{ $t('products.local_example') }}"></label>
        <div class="rc-grid-2">
            <label class="rc-field"><span>{{ $t('products.price_each') }}</span><input name="price" type="number" inputmode="numeric" min="1" step="1" class="rc-input rc-num" required value="{{ old('kind') === 'local' ? old('price') : '' }}"></label>
            <label class="rc-field"><span>{{ $t('products.reorder') }}</span><input name="reorder_level" type="number" inputmode="numeric" min="0" step="1" class="rc-input rc-num" value="{{ old('kind') === 'local' ? old('reorder_level') : '' }}"></label>
        </div>
        <label class="rc-choice"><input type="checkbox" name="not_medicine" value="1" required><span>{{ $t('products.not_medicine') }}</span></label>
        <button class="rc-btn rc-btn--secondary" type="submit">{{ $t('products.add_local') }}</button>
    </form>
</main>
@endsection
