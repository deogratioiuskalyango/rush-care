@extends('plugins/rush-care::counter.layout')
@php($t = fn ($k, $r = []) => trans('plugins/rush-care::counter.credit.'.$k, $r))
@php($ugx = fn ($v) => \Botble\RushCare\Domain\Money::format((int) $v))
@php($p = fn ($k, $r = []) => trans('plugins/rush-care::counter.privacy.'.$k, $r))
@section('title', $customer->name)
@section('content')
<main class="rc-main rc-narrow">
    <a class="rc-link-btn" href="{{ route('rush-care.counter.credit') }}">← {{ $t('title') }}</a>
    @if (session('status'))<div class="rc-alert rc-alert--ok" role="status">{{ session('status') }}</div>@endif
    @error('remind')<div class="rc-alert rc-alert--warn" role="alert">{{ $message }}</div>@enderror

    <div class="rc-panel">
        <div class="rc-bigrow"><span>{{ $t('owes') }}</span><strong class="rc-big rc-num">{{ $ugx($balance) }}</strong></div>
    </div>

    @if ($balance > 0)
        <form method="post" action="{{ route('rush-care.counter.customer.repay', $customer->id) }}" class="rc-panel" style="margin-top: var(--rc-space-4)" novalidate>
            @csrf
            <h2 style="margin-top: 0">{{ $t('repay') }}</h2>
            <label class="rc-field"><span>{{ $t('amount') }}</span>
                <input name="amount_ugx" type="number" inputmode="numeric" min="1" max="{{ $balance }}" step="1" required class="rc-input rc-input--big rc-num" value="{{ old('amount_ugx') }}" @error('amount_ugx') aria-invalid="true" aria-describedby="amount-error" @enderror>
                @error('amount_ugx')<div class="rc-error" id="amount-error">{{ $message }}</div>@enderror</label>
            <div class="rc-grid-2">
                <label class="rc-field"><span>{{ $t('method') }}</span>
                    <select name="method" class="rc-input">@foreach (\Botble\RushCare\Services\OwnerControlService::REPAY_METHODS as $m)<option value="{{ $m }}" @selected(old('method') === $m)>{{ trans('plugins/rush-care::counter.sell.'.$m) }}</option>@endforeach</select></label>
                <label class="rc-field"><span>{{ trans('plugins/rush-care::counter.sell.reference') }}</span>
                    <input name="reference" maxlength="64" class="rc-input" value="{{ old('reference') }}" @error('reference') aria-invalid="true" aria-describedby="ref-error" @enderror>
                    @error('reference')<div class="rc-error" id="ref-error">{{ $message }}</div>@enderror</label>
            </div>
            <button class="rc-btn" type="submit">{{ $t('save_repay') }}</button>
        </form>
    @endif

    @if ($canManage)
        <div class="rc-panel" style="margin-top: var(--rc-space-4)">
            <h2 style="margin-top: 0">{{ $t('sms') }}</h2>
            @if ($customer->consent_sms_at)
                <p>{{ $t('consent_on', ['date' => $customer->consent_sms_at->setTimezone('Africa/Kampala')->format('j M Y'), 'phone' => $customer->phone]) }}</p>
                @if ($reminderBlock === null)
                    <form method="post" action="{{ route('rush-care.counter.customer.remind', $customer->id) }}">@csrf<button class="rc-btn rc-btn--secondary" type="submit">{{ $t('remind') }}</button></form>
                @endif
                <form method="post" action="{{ route('rush-care.counter.customer.consent', $customer->id) }}" style="margin-top: var(--rc-space-3)">@csrf<input type="hidden" name="consent" value="0"><button class="rc-link-btn" type="submit">{{ $t('consent_withdraw') }}</button></form>
            @else
                <p class="rc-muted">{{ $t('consent_off') }}</p>
                <form method="post" action="{{ route('rush-care.counter.customer.consent', $customer->id) }}" novalidate>
                    @csrf
                    <input type="hidden" name="consent" value="1">
                    <label class="rc-field"><span>{{ trans('plugins/rush-care::counter.sell.customer_phone') }}</span>
                        <input name="phone" inputmode="tel" maxlength="20" class="rc-input rc-num" value="{{ old('phone', $customer->phone) }}" @error('phone') aria-invalid="true" aria-describedby="phone-error" @enderror>
                        @error('phone')<div class="rc-error" id="phone-error">{{ $message }}</div>@enderror</label>
                    <button class="rc-btn rc-btn--secondary" type="submit">{{ $t('consent_record') }}</button>
                </form>
            @endif
        </div>
    @endif

    @if ($canPrivacy && ! $customer->erased_at)
        <div class="rc-panel" style="margin-top: var(--rc-space-4)">
            <h2 style="margin-top: 0">{{ $p('title') }}</h2>
            <p class="rc-hint">{{ $p('intro') }}</p>
            <a class="rc-btn rc-btn--secondary" href="{{ route('rush-care.counter.customer.export', $customer->id) }}">{{ $p('export') }}</a>
            @if ($balance > 0)
                <p class="rc-hint" style="margin-top: var(--rc-space-4)">{{ $p('still_owes') }}</p>
            @else
            <form method="post" action="{{ route('rush-care.counter.customer.erase', $customer->id) }}" style="margin-top: var(--rc-space-4)">
                @csrf
                <label class="rc-choice"><input type="checkbox" name="confirm" value="1" required @error('confirm') aria-invalid="true" aria-describedby="erase-error" @enderror>
                    <span>{{ $p('confirm', ['name' => $customer->name]) }}</span></label>
                @error('confirm')<div class="rc-error" id="erase-error">{{ $message }}</div>@enderror
                <button class="rc-btn rc-btn--danger" type="submit">{{ $p('erase') }}</button>
            </form>
            @endif
        </div>
    @endif

    <h2>{{ $t('history') }}</h2>
    @if ($entries->isEmpty())
        <div class="rc-panel rc-empty"><p>{{ $t('history_empty') }}</p></div>
    @else
        <ul class="rc-list">
            @foreach ($entries as $e)
                <li class="rc-item"><div class="rc-item__head">
                    <span>{{ $e->kind === 'credit' ? $t('took') : $t('paid', ['method' => trans('plugins/rush-care::counter.sell.'.$e->method)]) }}
                        <span class="rc-muted">· {{ \Illuminate\Support\Carbon::parse($e->at, 'UTC')->setTimezone('Africa/Kampala')->format('j M') }}</span></span>
                    <span class="rc-num">{{ $e->kind === 'credit' ? '+' : '−' }}{{ $ugx($e->amount) }}</span>
                </div></li>
            @endforeach
        </ul>
    @endif
</main>
@endsection
