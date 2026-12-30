@extends('plugins/rush-care::counter.layout')
@php($t = fn ($k, $r = []) => trans('plugins/rush-care::counter.sales.'.$k, $r))
@php($money = fn (int $v) => \Botble\RushCare\Domain\Money::format($v))
@php($d = \Carbon\CarbonImmutable::parse($date))
@section('title', $t('title'))
@section('content')
<main class="rc-main rc-medium">
    <div class="rc-page-head">
        <nav class="rc-daynav" aria-label="{{ $t('title') }}">
            <a class="rc-icon-btn" href="{{ route('rush-care.counter.sales', ['date' => $d->subDay()->toDateString()]) }}" aria-label="{{ $t('prev') }}"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg></a>
            <strong>{{ $date === $today ? $t('today') : $d->isoFormat('ddd D MMM') }}</strong>
            @if ($date < $today)
                <a class="rc-icon-btn" href="{{ route('rush-care.counter.sales', ['date' => $d->addDay()->toDateString()]) }}" aria-label="{{ $t('next') }}"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg></a>
            @else
                <span class="rc-icon-btn" aria-hidden="true"></span>
            @endif
        </nav>
    </div>

    <div class="rc-strip">
        <div><span>{{ $t('total') }}</span><strong class="rc-num">{{ $money($day['total']) }}</strong></div>
        <div><span>{{ $t('count') }}</span><strong class="rc-num">{{ number_format($day['count']) }}</strong></div>
        <div><span>{{ $t('voids') }}</span><strong class="rc-num">{{ number_format($day['voids']) }}</strong></div>
    </div>

    @if ($sales->isEmpty())
        <div class="rc-panel rc-empty">
            <p>{{ $t('empty') }}</p>
            <a class="rc-btn rc-btn--inline" href="{{ route('rush-care.counter.sell') }}">{{ trans('plugins/rush-care::owner.dashboard.open_counter') }}</a>
        </div>
    @else
        <ul class="rc-list">
            @foreach ($sales as $s)
                @php($flags = json_decode((string) $s->flags, true) ?: [])
                <li>
                    <a class="rc-sale-row{{ $s->void_reason !== null ? ' rc-sale-row--void' : '' }}" href="{{ route('rush-care.counter.sale', $s->id) }}">
                        <span class="rc-sale-row__time rc-num">{{ \Carbon\Carbon::parse($s->occurred_at, 'UTC')->timezone($shop->timezone ?: 'Africa/Kampala')->format('H:i') }}</span>
                        <span class="rc-sale-row__main">
                            {{ trans_choice('plugins/rush-care::counter.sales.items', (int) $s->line_count, ['count' => (int) $s->line_count]) }}
                            · {{ collect(explode(',', (string) $s->methods))->filter()->map(fn ($m) => trans('plugins/rush-care::counter.sell.'.$m))->implode(', ') }}
                            <span>{{ $s->seller !== '' ? $t('by', ['name' => $s->seller]) : '' }}</span>
                        </span>
                        @if ($s->void_reason !== null)
                            @include('plugins/rush-care::counter._badge', ['tone' => 'danger', 'text' => $t('voided')])
                        @elseif ($flags)
                            @include('plugins/rush-care::counter._badge', ['tone' => 'warn', 'text' => $t('flagged')])
                        @endif
                        <span class="rc-sale-row__total rc-num">{{ $money((int) $s->total_ugx) }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
        <p class="rc-hint" style="margin-top: var(--rc-space-3)">{{ $t('unsynced') }}</p>
    @endif
</main>
@endsection
