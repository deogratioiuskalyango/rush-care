@extends('plugins/rush-care::counter.layout')
@php($t = fn ($k, $r = []) => trans('plugins/rush-care::counter.'.$k, $r))
@php($money = fn (int $v) => \Botble\RushCare\Domain\Money::format($v))
@php($tz = $shop->timezone ?: 'Africa/Kampala')
@php($at = \Carbon\Carbon::parse($sale->getRawOriginal('occurred_at'), 'UTC')->timezone($tz))
@php($cashPay = $payments->firstWhere('method', 'cash'))
@section('title', $t('sales.sale'))
@section('content')
<main class="rc-main rc-narrow">
    <div class="rc-page-head">
        <a class="rc-link-btn" href="{{ route('rush-care.counter.sales', ['date' => $sale->getAttribute('business_date')]) }}">← {{ $t('sales.back') }}</a>
    </div>
    @if (session('status'))<div class="rc-alert rc-alert--ok" role="status">{{ session('status') }}</div>@endif
    @if ($void)
        <div class="rc-alert rc-alert--danger">{{ $t('sales.voided_by', ['time' => \Carbon\Carbon::parse($void->getRawOriginal('occurred_at'), 'UTC')->timezone($tz)->format('H:i'), 'reason' => $void->reason]) }}</div>
    @endif

    <article class="rc-receipt{{ $void ? ' rc-receipt--void' : '' }}" aria-label="{{ $t('sell.receipt') }}">
        <header class="rc-receipt__head">
            <img src="/brand/logo.png" alt="Rush Care" width="113" height="28">
            <strong>{{ $shop->name }}</strong>
            <span>{{ $at->format('j M Y H:i') }} · {{ $t('sell.receipt_no', ['no' => strtoupper(substr(str_replace('-', '', $sale->id), -6))]) }}</span>
        </header>
        <ul class="rc-receipt__lines">
            @foreach ($lines as $l)
                <li><span>{{ $l->name }}</span><span class="rc-num">{{ $money((int) $l->line_total_ugx) }}</span><small>{{ number_format((int) $l->qty_base_units) }} {{ $l->base_unit }}{{ (int) $l->qty_base_units === 1 ? '' : 's' }} · {{ $t('stock.batch') }} {{ $l->batch_no }}</small></li>
            @endforeach
        </ul>
        <div class="rc-receipt__row rc-receipt__row--total"><span>{{ $t('sell.total') }}</span><span class="rc-num">{{ $money((int) $sale->getAttribute('total_ugx')) }}</span></div>
        @foreach ($payments as $p)
            <div class="rc-receipt__row"><span>{{ $t('sell.paid_by') }}</span><span>{{ $t('sell.'.$p->getAttribute('method')) }}{{ $p->getAttribute('reference') ? ' · '.$p->getAttribute('reference') : '' }}</span></div>
        @endforeach
        @if ($cashPay && (int) $cashPay->getAttribute('change_ugx') > 0)
            <div class="rc-receipt__row"><span>{{ $t('sell.change') }}</span><span class="rc-num">{{ $money((int) $cashPay->getAttribute('change_ugx')) }}</span></div>
        @endif
        <p class="rc-receipt__foot">{{ $t('sell.thanks') }}</p>
    </article>

    @if ($prescription)
        <section class="rc-panel rc-rx" aria-labelledby="rx-title">
            <h2 id="rx-title">{{ $t('rx.title') }}</h2>
            <dl class="rc-dl">
                <dt>{{ $t('sell.rx_prescriber') }}</dt><dd>{{ $prescription->prescriber_name }}</dd>
                @if ($prescription->prescriber_facility)<dt>{{ $t('sell.rx_facility') }}</dt><dd>{{ $prescription->prescriber_facility }}</dd>@endif
                <dt>{{ $t('sell.rx_patient') }}</dt><dd>{{ $prescription->patient_name }}</dd>
                <dt>{{ $t('sell.rx_date') }}</dt><dd>{{ $prescription->issued_on->format('j M Y') }}</dd>
            </dl>
            @if ($prescription->photo_path)
                <a class="rc-batch__act" href="{{ route('rush-care.counter.sale.rx.photo', $sale->id) }}" target="_blank" rel="noopener">{{ $t('rx.open_photo') }}</a>
            @endif
            <form method="post" action="{{ route('rush-care.counter.sale.rx.upload', $sale->id) }}" enctype="multipart/form-data">
                @csrf
                <label class="rc-field"><span>{{ $prescription->photo_path ? $t('rx.replace_photo') : $t('rx.photo') }}</span>
                    <input type="file" name="photo" class="rc-input" accept="image/jpeg,image/png" capture="environment" required>
                    @error('photo')<div class="rc-error">{{ $message }}</div>@enderror</label>
                <button type="submit" class="rc-btn rc-btn--secondary">{{ $t('rx.save_photo') }}</button>
            </form>
            <p class="rc-hint">{{ $t('rx.private') }}</p>
        </section>
    @endif

    <div class="rc-stack" style="max-width: 360px; margin: var(--rc-space-4) auto 0">
        <button type="button" class="rc-btn rc-btn--secondary" onclick="window.print()">{{ $t('sell.print') }}</button>
        @if ($canVoid && ! $void)
            <button type="button" class="rc-btn rc-btn--secondary rc-danger-text" data-void-open>{{ $t('sales.void') }}</button>
        @endif
    </div>

    @if ($canVoid && ! $void)
        <dialog id="rc-void" class="rc-dialog" aria-labelledby="rc-void-title" @if ($errors->has('reason')) data-open @endif>
            <h2 id="rc-void-title">{{ $t('sales.void_title') }}</h2>
            <p>{{ $t('sales.void_body') }}</p>
            <form method="post" action="{{ route('rush-care.counter.sale.void', $sale->id) }}">
                @csrf
                <label class="rc-field"><span>{{ $t('sales.void_reason_label') }}</span>
                    <textarea name="reason" class="rc-input" required minlength="3" maxlength="255" aria-describedby="void-hint{{ $errors->has('reason') ? ' reason-error' : '' }}" @if ($errors->has('reason')) aria-invalid="true" @endif>{{ old('reason') }}</textarea>
                    <small id="void-hint">{{ $t('sales.void_reason_hint') }}</small>
                    @error('reason')<div class="rc-error" id="reason-error">{{ $message }}</div>@enderror
                </label>
                <div class="rc-stack">
                    <button type="submit" class="rc-btn rc-btn--danger">{{ $t('sales.void_confirm') }}</button>
                    <button type="button" class="rc-btn rc-btn--secondary" data-void-close>{{ $t('sell.close') }}</button>
                </div>
            </form>
        </dialog>
        <script>
        (() => {
            const d = document.getElementById('rc-void');
            document.querySelector('[data-void-open]').addEventListener('click', () => d.showModal());
            d.querySelector('[data-void-close]').addEventListener('click', () => d.close());
            if (d.hasAttribute('data-open')) d.showModal();
        })();
        </script>
    @endif
</main>
@endsection
