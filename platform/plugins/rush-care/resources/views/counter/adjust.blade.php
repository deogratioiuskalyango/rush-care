@extends('plugins/rush-care::counter.layout')
@php($t = fn ($k, $r = []) => trans('plugins/rush-care::counter.adjust.'.$k, $r))
@php($item = $batch->shopProduct)
@section('title', $t('title'))
@section('content')
<main class="rc-main rc-narrow">
    <a class="rc-link-btn" href="{{ route('rush-care.counter.stock') }}">← {{ trans('plugins/rush-care::counter.nav.stock') }}</a>
    <form method="post" action="{{ route('rush-care.counter.adjust.store', $batch->id) }}" class="rc-panel" novalidate>
        @csrf
        <h2 style="margin-top: 0">{{ $item->local_name ?? $item->product?->name }}</h2>
        <p class="rc-muted">{{ $t('batch', ['no' => $batch->batch_no, 'date' => $batch->expiry_date->format('j M Y')]) }}</p>
        <div class="rc-bigrow"><span>{{ $t('on_hand') }}</span><strong class="rc-big rc-num">{{ number_format($onHand) }}</strong></div>

        <fieldset class="rc-field" style="border: 0; padding: 0; margin: 0">
            <legend><span>{{ $t('why') }}</span></legend>
            <div class="rc-stack">
                @foreach ($reasons as $r)
                    <label class="rc-choice"><input type="radio" name="reason" value="{{ $r }}" @checked(old('reason', 'count_down') === $r)><span>{{ $t('reasons.'.$r) }}</span></label>
                @endforeach
            </div>
        </fieldset>
        <label class="rc-field"><span>{{ $t('qty') }}</span>
            <input name="qty" type="number" inputmode="numeric" min="1" step="1" required class="rc-input rc-input--big rc-num" value="{{ old('qty') }}" @error('qty') aria-invalid="true" aria-describedby="qty-error" @enderror>
            <small>{{ $t('qty_hint') }}</small>
            @error('qty')<div class="rc-error" id="qty-error">{{ $message }}</div>@enderror</label>
        <label class="rc-field"><span>{{ $t('note') }}</span>
            <input name="note" maxlength="200" class="rc-input" value="{{ old('note') }}" @error('note') aria-invalid="true" aria-describedby="note-error" @enderror>
            @error('note')<div class="rc-error" id="note-error">{{ $message }}</div>@enderror</label>
        <button class="rc-btn" type="submit">{{ $t('save') }}</button>
    </form>
</main>
@endsection
