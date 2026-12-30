@extends('plugins/rush-care::counter.layout')
@php($t = fn ($k, $r = []) => trans('plugins/rush-care::counter.close.'.$k, $r))
@php($ugx = fn ($v) => \Botble\RushCare\Domain\Money::format((int) $v))
@section('title', $t('title'))
@section('content')
<main class="rc-main rc-narrow">
    @if ($r = session('rc_count'))
        <div class="rc-alert rc-alert--{{ $r['status'] === 'ok' ? 'ok' : 'warn' }}" role="status">
            {{ $r['status'] === 'ok' ? $t('result_ok') : $t('result_'.$r['status'], ['diff' => $ugx(abs($r['variance']))]) }}
        </div>
    @endif
    <div class="rc-panel">
        <div class="rc-bigrow"><span>{{ $t('expected') }}</span><strong class="rc-big rc-num">{{ $ugx($expected) }}</strong></div>
        <p class="rc-hint">{{ $t('expected_hint') }}</p>
        <dl class="rc-dl">
            @foreach (['mtn_momo', 'airtel_money', 'credit', ...(($byMethod['web'] ?? 0) > 0 ? ['web'] : [])] as $m)
                <div><dt>{{ trans('plugins/rush-care::counter.sell.'.$m) }}</dt><dd class="rc-num">{{ $ugx($byMethod[$m] ?? 0) }}</dd></div>
            @endforeach
        </dl>
    </div>
    <form method="post" action="{{ route('rush-care.counter.close.store') }}" class="rc-panel" style="margin-top: var(--rc-space-4)" novalidate>
        @csrf
        <label class="rc-field"><span>{{ $t('counted') }}</span>
            <input name="counted_ugx" type="number" inputmode="numeric" min="0" step="1" required class="rc-input rc-input--big rc-num" placeholder="UGX" value="{{ old('counted_ugx') }}" @error('counted_ugx') aria-invalid="true" aria-describedby="counted-error" @enderror>
            @error('counted_ugx')<div class="rc-error" id="counted-error">{{ $message }}</div>@enderror</label>
        <label class="rc-field"><span>{{ $t('note') }}</span><input name="note" maxlength="200" class="rc-input" value="{{ old('note') }}"></label>
        <button class="rc-btn" type="submit">{{ $t('save') }}</button>
        @if ($last)
            <p class="rc-hint rc-num">{{ $t('last', ['counted' => $ugx($last->counted_ugx), 'time' => \Illuminate\Support\Carbon::parse($last->occurred_at, 'UTC')->setTimezone('Africa/Kampala')->format('H:i')]) }}</p>
        @endif
    </form>
</main>
@endsection
