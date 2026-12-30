@extends('plugins/rush-care::counter.layout')
@php($t = fn ($k, $r = []) => trans('plugins/rush-care::counter.billing.'.$k, $r))
@php($ugx = fn ($v) => \Botble\RushCare\Domain\Money::format((int) $v))
@php($until = \Carbon\Carbon::parse($status['paid_until']))
@section('title', $t('title'))
@section('content')
<main class="rc-main rc-narrow">
    @if (session('status'))<div class="rc-alert rc-alert--{{ $status['state'] === 'active' ? 'ok' : 'warn' }}" role="status">{{ session('status') }}</div>@endif
    <div class="rc-panel">
        <p class="rc-hint" style="margin-top: 0">{{ $t('plan') }}</p>
        @if ($status['state'] === 'active')
            <p class="rc-big rc-big--date">{{ $t('paid_until', ['date' => $until->format('j M Y')]) }}</p>
            <p class="rc-muted rc-num">{{ trans_choice('plugins/rush-care::counter.billing.days_left', $status['days_left'], ['n' => $status['days_left']]) }}</p>
        @elseif ($status['state'] === 'grace')
            <p class="rc-big rc-warn-text">{{ $t('overdue') }}</p>
            <p>{{ $t('grace_body', ['date' => $until->copy()->addDays($prices['grace_days'])->format('j M Y')]) }}</p>
        @else
            <p class="rc-big rc-danger-text">{{ $t('read_only') }}</p>
            <p>{{ $t('read_only_body') }}</p>
        @endif
    </div>

    <form method="post" action="{{ route('rush-care.counter.billing.pay') }}" class="rc-panel" style="margin-top: var(--rc-space-4)" novalidate>
        @csrf
        <fieldset class="rc-fieldset" @error('months') aria-describedby="months-error" @enderror>
            <legend>{{ $t('how_long') }}</legend>
            @error('months')<div class="rc-error" id="months-error">{{ $message }}</div>@enderror
            @foreach ([1, 3, 6, 12] as $m)
                <label class="rc-choice"><input type="radio" name="months" value="{{ $m }}" @checked((int) old('months', 1) === $m)>
                    <span class="rc-num">{{ trans_choice('plugins/rush-care::counter.billing.months', $m, ['n' => $m]) }} · {{ $ugx($prices['monthly_ugx'] * $m) }}</span></label>
            @endforeach
        </fieldset>
        <label class="rc-field"><span>{{ $t('phone') }}</span>
            <input name="phone" inputmode="tel" maxlength="16" class="rc-input rc-num" required value="{{ old('phone') }}" placeholder="07XX XXX XXX" @error('phone') aria-invalid="true" aria-describedby="phone-error" @enderror>
            <small>{{ $t('phone_hint') }}</small>
            @error('phone')<div class="rc-error" id="phone-error">{{ $message }}</div>@enderror</label>
        <button class="rc-btn" type="submit">{{ $manual ? $t('request') : $t('pay') }}</button>
        @if ($manual)<p class="rc-hint">{{ $manualText ?: $t('manual_default') }}</p>@endif
    </form>

    @if ($referralLink)
        <div class="rc-panel" style="margin-top: var(--rc-space-4)">
            <h2 style="margin-top: 0">{{ $t('refer_title') }}</h2>
            <p>{{ $t('refer_body') }}</p>
            <p class="rc-num" style="word-break: break-all"><strong>{{ $referralLink }}</strong></p>
            <a class="rc-btn rc-btn--secondary" target="_blank" rel="noopener" href="https://wa.me/?text={{ rawurlencode($t('refer_message', ['link' => $referralLink])) }}">{{ $t('refer_share') }}</a>
        </div>
    @endif

    <h2>{{ $t('history') }}</h2>
    @if ($invoices->isEmpty())
        <div class="rc-panel rc-empty"><p>{{ $t('history_empty') }}</p></div>
    @else
        <ul class="rc-list">
            @foreach ($invoices as $i)
                <li class="rc-item"><div class="rc-item__head">
                    <span>{{ $i->kind === 'setup' ? $t('setup_fee') : ($i->kind === 'referral' ? $t('referral_month', ['shop' => $i->note]) : trans_choice('plugins/rush-care::counter.billing.months', $i->months, ['n' => $i->months])) }}
                        <span class="rc-muted">· {{ $i->created_at->timezone('Africa/Kampala')->format('j M Y') }} · {{ $t('state_'.$i->status) }}</span></span>
                    <span class="rc-num">{{ $ugx($i->amount_ugx) }}</span>
                </div></li>
            @endforeach
        </ul>
    @endif
</main>
@endsection
