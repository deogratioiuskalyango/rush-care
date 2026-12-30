@extends('plugins/rush-care::counter.layout')
@php($t = fn ($k, $r = []) => trans('plugins/rush-care::owner.dashboard.'.$k, $r))
@php($money = fn (int $v) => \Botble\RushCare\Domain\Money::format($v))
@php($short = fn (int $v) => $v >= 1_000_000 ? rtrim(rtrim(number_format($v / 1_000_000, 1), '0'), '.').'M' : ($v >= 1000 ? rtrim(rtrim(number_format($v / 1000, 1), '0'), '.').'k' : (string) $v))
@section('title', $t('title'))
@section('content')
<main class="rc-main">
    @if (session('status'))<div class="rc-alert rc-alert--ok" role="status">{{ session('status') }}</div>@endif

    @if ($setup)
        @php($left = collect($setup)->where('done', false)->count())
        <section class="rc-panel" aria-labelledby="rc-setup" style="margin-bottom: var(--rc-space-4)">
            <div class="rc-panel__head"><h2 id="rc-setup">{{ $t('setup.title') }}</h2>
                <span class="rc-muted rc-num">{{ trans_choice('plugins/rush-care::owner.dashboard.setup.left', $left, ['n' => $left]) }}</span></div>
            <ol class="rc-steps">
                @foreach ($setup as $i => $step)
                    <li @if ($step['done']) data-done @endif>
                        <span class="rc-step__dot" aria-hidden="true">@if ($step['done'])&#10003;@else{{ $i + 1 }}@endif</span>
                        <div class="rc-step__body">
                            <strong>{{ $t('setup.'.$step['key']) }}</strong>
                            @if ($step['done'])
                                <span class="rc-muted">{{ $t('setup.done') }}</span>
                            @else
                                <span class="rc-muted">{{ $t('setup.'.$step['key'].'_hint') }}</span><br>
                                <a href="{{ $step['route'] }}">{{ $t('setup.'.$step['key'].'_go') }}</a>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
            <form method="post" action="{{ route('rush-care.counter.setup.done') }}">@csrf
                <button class="rc-btn {{ $left === 0 ? '' : 'rc-btn--ghost' }}" type="submit">{{ $left === 0 ? $t('setup.finish') : $t('setup.hide') }}</button></form>
        </section>
    @endif

    <div class="rc-dash">
        <section class="rc-hero rc-dash__wide" aria-labelledby="rc-sales-today">
            <h2 id="rc-sales-today" class="rc-hero__label">{{ $t('sales_today') }} · {{ \Carbon\CarbonImmutable::parse($today)->isoFormat('ddd D MMM') }}</h2>
            <p class="rc-hero__total rc-num">{{ $money($day['total']) }}</p>
            <div class="rc-hero__meta">
                <span>{{ trans_choice('plugins/rush-care::owner.dashboard.sales_count', $day['count'], ['count' => $day['count']]) }}</span>
                <span>{{ $t('yesterday', ['amount' => $money($yesterday['total'])]) }}</span>
                @if ($day['voids'] > 0)<span>{{ trans_choice('plugins/rush-care::owner.dashboard.voids', $day['voids'], ['count' => $day['voids'], 'amount' => $money($day['voided_ugx'])]) }}</span>@endif
            </div>
            <div class="rc-hero__actions">
                <a class="rc-btn" href="{{ route('rush-care.counter.sell') }}">{{ $t('open_counter') }}</a>
                <a class="rc-btn rc-btn--ghost" href="{{ route('rush-care.counter.sales') }}">{{ $t('see_sales') }}</a>
            </div>
        </section>

        <section class="rc-kpis rc-dash__wide" aria-label="{{ $t('numbers') }}">
            <div class="rc-kpi"><span>{{ $t('kpi.count') }}</span><strong class="rc-num">{{ number_format($day['count']) }}</strong></div>
            <div class="rc-kpi"><span>{{ $t('kpi.average') }}</span><strong class="rc-num">{{ $money($day['count'] > 0 ? intdiv($day['total'], $day['count']) : 0) }}</strong></div>
            <div class="rc-kpi"><span>{{ $t('kpi.stock_value') }}</span><strong class="rc-num">{{ $money($stockValue) }}</strong></div>
            <div class="rc-kpi"><span>{{ $t('kpi.attention') }}</span><strong class="rc-num">{{ count($attention) }}</strong></div>
        </section>

        <section class="rc-panel" aria-labelledby="rc-week">
            @php($max = max(1, max(array_column($series, 'total'))))
            @php($best = array_search(max(array_column($series, 'total')), array_column($series, 'total'), true))
            <div class="rc-panel__head"><h2 id="rc-week">{{ $t('week_title') }}</h2><span class="rc-muted rc-num">{{ $money(array_sum(array_column($series, 'total'))) }}</span></div>
            {{-- One series: one hue, no legend. Values printed on today and the best day only; every bar has a tooltip. --}}
            <ol class="rc-bars" aria-hidden="true">
                @foreach ($series as $i => $pt)
                    @php($isToday = $pt['date'] === $today)
                    @php($label = \Carbon\CarbonImmutable::parse($pt['date'])->isoFormat('ddd D MMM'))
                    <li class="rc-bars__col{{ $isToday ? ' rc-bars__col--today' : '' }}" title="{{ $label }}: {{ $money($pt['total']) }}">
                        <span class="rc-bars__val rc-num">{{ ($isToday || ($i === $best && $pt['total'] > 0)) ? $short($pt['total']) : '' }}</span>
                        <span class="rc-bars__bar" style="height: {{ $pt['total'] > 0 ? max(2, (int) round(85 * $pt['total'] / $max)) : 0 }}%"></span>
                        <span class="rc-bars__day">{{ $isToday ? $t('today_short') : \Carbon\CarbonImmutable::parse($pt['date'])->isoFormat('ddd') }}</span>
                    </li>
                @endforeach
            </ol>
            <table class="rc-visually-hidden">
                <caption>{{ $t('week_title') }}</caption>
                <tr><th scope="col">{{ $t('day') }}</th><th scope="col">{{ trans('plugins/rush-care::counter.sales.total') }}</th></tr>
                @foreach ($series as $pt)<tr><td>{{ $pt['date'] }}</td><td>{{ $money($pt['total']) }}</td></tr>@endforeach
            </table>
        </section>

        <section class="rc-panel" aria-labelledby="rc-attn">
            <div class="rc-panel__head"><h2 id="rc-attn">{{ $t('attention_title') }}</h2></div>
            @if ($attention === [])
                <p class="rc-muted" style="margin: 0">{{ $t('attention_none') }}</p>
            @else
                <ul class="rc-attn">
                    @foreach ($attention as $a)
                        <li>
                            @include('plugins/rush-care::counter._badge', ['tone' => $a['tone'], 'text' => $t('attn.'.$a['kind'])])
                            <div>
                                @if ($a['kind'] === 'flagged')
                                    <strong>{{ trans_choice('plugins/rush-care::owner.dashboard.flagged_body', $a['qty'], ['count' => $a['qty']]) }}</strong>
                                    <a href="{{ route('rush-care.counter.sales') }}">{{ $t('see_sales') }}</a>
                                @else
                                    <strong>{{ $a['name'] }}</strong>
                                    <span class="rc-muted">{{ match ($a['kind']) {
                                        'expired', 'recalled' => $t('attn_detail.batch', ['batch' => $a['detail']]),
                                        'expiring' => $t('attn_detail.days', ['days' => $a['detail']]),
                                        'out' => $t('attn_detail.out'),
                                        default => $t('attn_detail.low'),
                                    } }}</span>
                                @endif
                            </div>
                            @if ($a['kind'] !== 'flagged' && $a['kind'] !== 'out')<span class="rc-attn__qty rc-num">{{ number_format($a['qty']) }}</span>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="rc-panel rc-dash__wide" aria-labelledby="rc-top">
            <div class="rc-panel__head"><h2 id="rc-top">{{ $t('top_title') }}</h2></div>
            @if ($top->isEmpty())
                <div class="rc-empty" style="padding: var(--rc-space-4) 0">
                    <p><strong>{{ $t('empty_title') }}</strong><br>{{ $t('empty_body') }}</p>
                    <a class="rc-btn rc-btn--inline" href="{{ route('rush-care.counter.stock-in') }}">{{ $t('add_stock') }}</a>
                </div>
            @else
                <ol class="rc-top5">
                    @foreach ($top as $p)
                        <li><div><strong>{{ $p->name }}</strong><span class="rc-num">{{ number_format($p->qty) }} {{ $p->base_unit }}{{ $p->qty === 1 ? '' : 's' }}</span></div><strong class="rc-num">{{ $money($p->total) }}</strong></li>
                    @endforeach
                </ol>
            @endif
        </section>
        @php($x = fn ($k, $r = []) => trans('plugins/rush-care::counter.owner_extra.'.$k, $r))
        <section class="rc-panel" aria-labelledby="rc-cash">
            <div class="rc-panel__head"><h2 id="rc-cash">{{ $x('cash') }}</h2><a href="{{ route('rush-care.counter.close') }}">{{ trans('plugins/rush-care::counter.nav.close') }}</a></div>
            @if ($cashCount)
                @php($v = (int) $cashCount->variance_ugx)
                <div class="rc-bigrow"><span>{{ trans('plugins/rush-care::counter.close.counted') }}</span><strong class="rc-num">{{ $money((int) $cashCount->counted_ugx) }}</strong></div>
                @include('plugins/rush-care::counter._badge', ['tone' => $v === 0 ? 'ok' : 'danger', 'text' => $v === 0 ? trans('plugins/rush-care::counter.close.result_ok') : trans('plugins/rush-care::counter.close.result_'.($v < 0 ? 'short' : 'over'), ['diff' => $money(abs($v))])])
            @else
                <p class="rc-muted" style="margin: 0">{{ $x('cash_none') }} {{ trans('plugins/rush-care::counter.close.expected') }}: <span class="rc-num">{{ $money($cashExpected) }}</span></p>
            @endif
        </section>

        <section class="rc-panel" aria-labelledby="rc-staff">
            <div class="rc-panel__head"><h2 id="rc-staff">{{ $x('per_attendant') }}</h2></div>
            @if ($perAttendant->isEmpty())
                <p class="rc-muted" style="margin: 0">{{ $x('per_attendant_none') }}</p>
            @else
                <dl class="rc-dl">@foreach ($perAttendant as $p)<div><dt>{{ $p->seller }} · {{ $p->count }}</dt><dd class="rc-num">{{ $money($p->total) }}</dd></div>@endforeach</dl>
            @endif
        </section>

        <section class="rc-panel" aria-labelledby="rc-exp">
            <div class="rc-panel__head"><h2 id="rc-exp">{{ $x('expiring') }}</h2><a href="{{ route('rush-care.counter.stock') }}">{{ $x('see_all') }}</a></div>
            @if ($expiring->isEmpty())
                <p class="rc-muted" style="margin: 0">{{ $x('expiring_none') }}</p>
            @else
                <dl class="rc-dl">@foreach ($expiring as $b)<div><dt>{{ $b->name }} · {{ $b->batch_no }}</dt><dd class="rc-num">{{ \Carbon\CarbonImmutable::parse($b->expiry_date)->format('j M Y') }} · {{ number_format($b->on_hand) }}</dd></div>@endforeach</dl>
            @endif
        </section>

        <section class="rc-panel" aria-labelledby="rc-credit">
            <div class="rc-panel__head"><h2 id="rc-credit">{{ $x('credit') }}</h2><a href="{{ route('rush-care.counter.credit') }}">{{ $x('see_all') }}</a></div>
            @if ($credit->isEmpty())
                <p class="rc-muted" style="margin: 0">{{ $x('credit_none') }}</p>
            @else
                <dl class="rc-dl">@foreach ($credit as $c)<div><dt><a href="{{ route('rush-care.counter.customer', $c->id) }}">{{ $c->name }}</a></dt><dd class="rc-num">{{ $money($c->owed) }}</dd></div>@endforeach</dl>
            @endif
        </section>

        <section class="rc-panel rc-dash__wide" aria-labelledby="rc-sum">
            <div class="rc-panel__head"><h2 id="rc-sum">{{ $x('summary') }}</h2>
                @if ($summary?->sent_at)<span class="rc-muted">{{ $x('summary_sent', ['time' => $summary->sent_at->setTimezone('Africa/Kampala')->format('H:i')]) }}</span>@endif</div>
            <form method="post" action="{{ route('rush-care.counter.summary-phone') }}" class="rc-grid-2" style="align-items: end" novalidate>
                @csrf
                <label class="rc-field"><span>{{ $x('phone') }}</span>
                    <input name="summary_phone" inputmode="tel" maxlength="20" class="rc-input rc-num" value="{{ old('summary_phone', $shop->summary_phone) }}" aria-describedby="sum-hint @error('summary_phone') sum-error @enderror" @error('summary_phone') aria-invalid="true" @enderror>
                    <small id="sum-hint">{{ $x('phone_hint') }}</small>
                    @error('summary_phone')<div class="rc-error" id="sum-error">{{ $message }}</div>@enderror</label>
                <button class="rc-btn rc-btn--secondary" type="submit">{{ $x('save') }}</button>
            </form>
        </section>
    </div>
</main>
@endsection
