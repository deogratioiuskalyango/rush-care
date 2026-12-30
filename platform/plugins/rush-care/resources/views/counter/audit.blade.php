@extends('plugins/rush-care::counter.layout')
@php($t = fn ($k, $r = []) => trans('plugins/rush-care::counter.audit.'.$k, $r))
@php($ugx = fn ($v) => \Botble\RushCare\Domain\Money::format((int) $v))
@section('title', $t('title'))
@section('content')
<main class="rc-main rc-medium">
    <form method="get" class="rc-grid-2" style="align-items: end; margin-bottom: var(--rc-space-4)">
        <label class="rc-field"><span>{{ $t('day') }}</span><input type="date" name="date" value="{{ $date }}" class="rc-input" onchange="this.form.submit()"></label>
        <label class="rc-field"><span>{{ $t('who') }}</span>
            <select name="who" class="rc-input" onchange="this.form.submit()">
                <option value="">{{ $t('everyone') }}</option>
                @foreach ($people as $p)<option value="{{ $p['id'] }}" @selected($who === $p['id'])>{{ $p['name'] }}</option>@endforeach
            </select></label>
        <noscript><button class="rc-btn rc-btn--secondary" type="submit">{{ $t('show') }}</button></noscript>
    </form>
    @if ($rows->isEmpty())
        <div class="rc-panel rc-empty"><p>{{ $t('empty') }}</p></div>
    @else
        <ul class="rc-list">
            @foreach ($rows as $r)
                @php($a = is_string($r->after) ? (json_decode($r->after, true) ?: []) : (array) $r->after)
                @php($label = 'plugins/rush-care::counter.audit.actions.'.str_replace('.', '_', $r->action))
                <li class="rc-item">
                    <div class="rc-item__head">
                        <div class="rc-item__name">{{ trans()->has($label) ? trans($label) : $r->action }}</div>
                        <span class="rc-muted rc-num">{{ \Illuminate\Support\Carbon::parse($r->occurred_at, 'UTC')->setTimezone('Africa/Kampala')->format('H:i') }}</span>
                    </div>
                    <div class="rc-item__meta">
                        <span>{{ $r->actor_name ?: $t('system') }}</span>
                        @isset($a['total'])<span class="rc-num">{{ $ugx($a['total']) }}</span>@endisset
                        @if (! empty($a['discount']))@include('plugins/rush-care::counter._badge', ['tone' => 'warn', 'text' => $t('discount', ['amount' => $ugx($a['discount'])])])@endif
                        @if (! empty($a['reason']) && is_string($a['reason']))<span>{{ trans()->has('plugins/rush-care::counter.adjust.reasons.'.$a['reason']) ? trans('plugins/rush-care::counter.adjust.reasons.'.$a['reason']) : $a['reason'] }}</span>@endif
                        @isset($a['qty'])<span class="rc-num">{{ $a['qty'] > 0 ? '+' : '' }}{{ number_format($a['qty']) }}</span>@endisset
                        @isset($a['variance'])<span class="rc-num">{{ $t('variance', ['amount' => $ugx($a['variance'])]) }}</span>@endisset
                        @isset($a['amount'])<span class="rc-num">{{ $ugx($a['amount']) }}</span>@endisset
                        @foreach ($a['flags'] ?? [] as $f)@include('plugins/rush-care::counter._badge', ['tone' => 'danger', 'text' => $f])@endforeach
                        @if (in_array($r->action, ['sale', 'sale.void'], true))<a class="rc-batch__act" href="{{ route('rush-care.counter.sale', $r->subject_id) }}">{{ $t('open') }}</a>@endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</main>
@endsection
