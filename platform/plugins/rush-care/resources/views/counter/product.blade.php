@extends('plugins/rush-care::counter.layout')
@php($t = fn ($k, $r = []) => trans('plugins/rush-care::counter.'.$k, $r))
@section('title', $t('products.edit'))
@section('content')
<main class="rc-main rc-narrow">
    @if (session('status'))<div class="rc-alert rc-alert--ok" role="status">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="rc-alert rc-alert--danger" role="alert">{{ $errors->first() }}</div>@endif
    <form method="post" action="{{ route('rush-care.counter.product.update', $item->id) }}" class="rc-panel">
        @csrf
        <h2 style="margin-top: 0">{{ $item->displayName() }}</h2>
        @php($unit = $item->product->base_unit ?? $t('sell.unit'))
        <label class="rc-field">
            <span>{{ $t('products.price_per', ['unit' => $unit]) }}</span>
            <input name="price" type="number" inputmode="numeric" min="1" step="1" class="rc-input rc-input--big rc-num" required value="{{ old('price', $item->price_per_base_unit_ugx) }}">
        </label>
        @foreach ($item->product?->packUnits ?? [] as $pack)
            <label class="rc-field">
                <span>{{ $t('products.pack_price', ['pack' => $pack->name, 'n' => $pack->base_units, 'unit' => $unit]) }}</span>
                <input name="pack_prices[{{ $pack->name }}]" type="number" inputmode="numeric" min="0" step="1" class="rc-input rc-num" value="{{ old('pack_prices.'.$pack->name, $item->pack_prices[$pack->name] ?? '') }}">
                <small>{{ $t('products.pack_hint', ['total' => \Botble\RushCare\Domain\Money::format($item->price_per_base_unit_ugx * $pack->base_units)]) }}</small>
            </label>
        @endforeach
        <label class="rc-field">
            <span>{{ $t('products.reorder') }}</span>
            <input name="reorder_level" type="number" inputmode="numeric" min="0" step="1" class="rc-input rc-num" value="{{ old('reorder_level', $item->reorder_level) }}">
            <small>{{ $t('products.reorder_hint', ['unit' => $unit]) }}</small>
        </label>
        <input type="hidden" name="active" value="0">
        <label class="rc-choice"><input type="checkbox" name="active" value="1" @checked(old('active', $item->active))><span>{{ $t('products.active') }}</span></label>
        <button class="rc-btn" type="submit">{{ $t('products.save') }}</button>
    </form>
    <p class="rc-hint" style="margin-top: var(--rc-space-3)"><a href="{{ route('rush-care.counter.products') }}">{{ $t('products.back') }}</a></p>
</main>
@endsection
