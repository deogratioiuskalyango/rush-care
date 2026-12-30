@extends('plugins/rush-care::counter.layout')
@php($t = fn ($k, $r = []) => trans('plugins/rush-care::counter.'.$k, $r))
@section('title', $t('stock_in.title'))
@section('content')
<main class="rc-main rc-narrow">
    @if (session('status'))<div class="rc-alert rc-alert--ok" role="status">{{ session('status') }}</div>@endif
    @error('form')<div class="rc-alert rc-alert--danger" role="alert">{{ $message }}</div>@enderror

    @if ($items->isEmpty())
        <div class="rc-panel rc-empty"><p>{{ $t('stock.empty') }}</p></div>
    @else
    <form method="post" action="{{ route('rush-care.counter.stock-in.store') }}" class="rc-panel" novalidate>
        @csrf
        @php($field = function (string $name) use ($errors) { return $errors->has($name) ? 'aria-invalid=true aria-describedby='.$name.'-error' : ''; })
        <label class="rc-field">
            <span>{{ $t('stock_in.product') }}</span>
            <select name="shop_product_id" id="rc-product" class="rc-input" required {{ $field('shop_product_id') }}>
                <option value="">{{ $t('stock_in.choose') }}</option>
                @foreach ($items as $item)
                    <option value="{{ $item->id }}" @selected(old('shop_product_id') === $item->id)
                        data-unit="{{ $item->product->base_unit ?? $t('sell.unit') }}"
                        data-packs='@json($item->product?->packUnits->map(fn ($p) => ['name' => $p->name, 'units' => $p->base_units])->values() ?? [])'>{{ $item->displayName() }}</option>
                @endforeach
            </select>
            @error('shop_product_id')<div class="rc-error" id="shop_product_id-error">{{ $message }}</div>@enderror
        </label>
        <div class="rc-grid-2">
            <label class="rc-field">
                <span>{{ $t('stock_in.batch_no') }}</span>
                <input name="batch_no" class="rc-input" value="{{ old('batch_no') }}" maxlength="64" autocapitalize="characters" autocomplete="off" required {{ $field('batch_no') }}>
                @error('batch_no')<div class="rc-error" id="batch_no-error">{{ $message }}</div>@enderror
            </label>
            <label class="rc-field">
                <span>{{ $t('stock_in.expiry') }}</span>
                <input name="expiry_date" type="date" class="rc-input" value="{{ old('expiry_date') }}" min="{{ now('Africa/Kampala')->addDay()->toDateString() }}" required {{ $field('expiry_date') }}>
                @error('expiry_date')<div class="rc-error" id="expiry_date-error">{{ $message }}</div>@enderror
            </label>
        </div>
        <div class="rc-grid-2">
            <label class="rc-field">
                <span>{{ $t('stock_in.pack') }}</span>
                <select name="pack" id="rc-pack" class="rc-input" required data-old="{{ old('pack', 'unit') }}" {{ $field('pack') }}>
                    <option value="unit">{{ $t('stock_in.unit', ['unit' => $t('sell.unit')]) }}</option>
                </select>
                @error('pack')<div class="rc-error" id="pack-error">{{ $message }}</div>@enderror
            </label>
            <label class="rc-field">
                <span>{{ $t('stock_in.qty') }}</span>
                <input name="qty" type="number" inputmode="numeric" min="1" step="1" class="rc-input rc-num" value="{{ old('qty') }}" required {{ $field('qty') }}>
                @error('qty')<div class="rc-error" id="qty-error">{{ $message }}</div>@enderror
            </label>
        </div>
        <label class="rc-field">
            <span>{{ $t('stock_in.pack_cost') }}</span>
            <input name="pack_cost_ugx" type="number" inputmode="numeric" min="0" step="1" class="rc-input rc-num" value="{{ old('pack_cost_ugx') }}" required {{ $field('pack_cost_ugx') }}>
            <small>{{ $t('stock_in.pack_cost_hint') }}</small>
            @error('pack_cost_ugx')<div class="rc-error" id="pack_cost_ugx-error">{{ $message }}</div>@enderror
        </label>
        <label class="rc-field">
            <span>{{ $t('stock_in.supplier') }}</span>
            <input name="supplier" class="rc-input" value="{{ old('supplier') }}" maxlength="160" autocomplete="off" {{ $field('supplier') }}>
            @error('supplier')<div class="rc-error" id="supplier-error">{{ $message }}</div>@enderror
        </label>
        <label class="rc-field">
            <span>{{ $t('stock_in.barcode') }}</span>
            <input name="barcode" class="rc-input rc-num" value="{{ old('barcode') }}" maxlength="64" inputmode="numeric" autocomplete="off" aria-describedby="barcode-hint" {{ $field('barcode') }}>
            <small id="barcode-hint">{{ $t('stock_in.barcode_hint') }}</small>
            @error('barcode')<div class="rc-error" id="barcode-error">{{ $message }}</div>@enderror
        </label>
        <button class="rc-btn" type="submit">{{ $t('stock_in.save') }}</button>
    </form>
    <script>
    // Fill "Counted in" with the chosen product's packs.
    (() => {
        const product = document.getElementById('rc-product'), pack = document.getElementById('rc-pack');
        const unitLabel = @json($t('stock_in.unit', ['unit' => '__UNIT__']));
        const fill = () => {
            const opt = product.selectedOptions[0], packs = JSON.parse(opt?.dataset.packs || '[]');
            const want = pack.value || pack.dataset.old;
            pack.replaceChildren(new Option(unitLabel.replace('__UNIT__', opt?.dataset.unit || ''), 'unit'),
                ...packs.map((p) => new Option(`${p.name} (${p.units})`, p.name)));
            pack.value = [...pack.options].some((o) => o.value === want) ? want : 'unit';
        };
        product.addEventListener('change', () => { pack.value = ''; fill(); });
        fill();
    })();
    </script>
    @endif
</main>
@endsection
