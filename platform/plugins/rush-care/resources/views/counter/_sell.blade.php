{{-- Sell, payment and done screens. Used by the signed-in counter (sell) and a paired phone (device). --}}
<div id="rc-sell" class="rc-sell">
    <section class="rc-sell__find" aria-label="{{ $t('sell.search') }}">
        <div class="rc-findbar">
            <div class="rc-search">
                <label for="rc-search" class="rc-visually-hidden">{{ $t('sell.search') }}</label>
                <svg class="rc-search__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                <input id="rc-search" type="search" class="rc-search__input" placeholder="{{ $t('sell.search') }}" aria-describedby="rc-scan-hint" autocomplete="off" autocorrect="off" spellcheck="false" enterkeyhint="search" autofocus>
                <button type="button" id="rc-clear" class="rc-icon-btn" aria-label="{{ $t('sell.clear') }}"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
            </div>
            <button type="button" id="rc-held-open" class="rc-held-btn" aria-haspopup="dialog">{{ $t('sell.held') }} <b id="rc-held-count" class="rc-num">0</b></button>
        </div>
        <p id="rc-scan-hint" class="rc-hint">{{ $t('sell.scan_hint') }}</p>
        <ul id="rc-results" class="rc-results" aria-live="polite"></ul>
    </section>
    <aside id="rc-cartbox" class="rc-sell__cart" data-open="false" aria-labelledby="rc-cart-title">
        <div class="rc-cart__head">
            <button type="button" id="rc-cart-toggle" class="rc-cart__toggle" aria-expanded="false" aria-controls="rc-cart">
                <span id="rc-cart-title">{{ $t('sell.cart') }}</span> · <span id="rc-count" class="rc-muted"></span>
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 15l6-6 6 6"/></svg>
            </button>
        </div>
        <ul id="rc-cart" class="rc-cart"></ul>
        <div class="rc-totalbar">
            <div class="rc-totalbar__sum"><span class="rc-muted">{{ $t('sell.total') }}</span><strong id="rc-total" class="rc-totalbar__total rc-num">UGX 0</strong></div>
            <button type="button" id="rc-hold" class="rc-btn rc-btn--secondary rc-totalbar__hold" disabled>{{ $t('sell.hold') }}</button>
            <button type="button" id="rc-take" class="rc-btn" disabled>{{ $t('sell.take_payment') }}</button>
        </div>
    </aside>
</div>

<section id="rc-pay" class="rc-sheet" hidden aria-labelledby="rc-pay-title">
    <div class="rc-sheet__head">
        <button type="button" id="rc-pay-back" class="rc-icon-btn" aria-label="{{ $t('sell.back') }}"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 6l-6 6l6 6"/></svg></button>
        <h2 id="rc-pay-title">{{ $t('sell.payment') }}</h2>
    </div>
    <div class="rc-sheet__body">
        <div class="rc-bigrow"><span>{{ $t('sell.total') }}</span><strong id="rc-pay-total" class="rc-big rc-num"></strong></div>
        <p id="rc-pay-sub" class="rc-hint rc-num" hidden></p>
        <button type="button" id="rc-disc-open" class="rc-link-btn" aria-expanded="false" aria-controls="rc-disc">{{ $t('sell.discount') }}</button>
        <div id="rc-disc" hidden>
            <div class="rc-grid-2">
                <label class="rc-field"><span>{{ $t('sell.discount_amount') }}</span><input id="rc-disc-amount" class="rc-input rc-num" inputmode="numeric" autocomplete="off" placeholder="UGX"></label>
                <label class="rc-field"><span>{{ $t('sell.discount_reason') }}</span><input id="rc-disc-reason" class="rc-input" maxlength="120" autocomplete="off"></label>
            </div>
        </div>
        <div class="rc-methods" role="group" aria-label="{{ $t('sell.paid_by') }}">
            {{-- MTN yellow and Airtel red are the networks' own colours: a recognition cue, not decoration. --}}
            @foreach (['cash' => '#146C2E', 'mtn_momo' => '#FFCB05', 'airtel_money' => '#E40000', 'credit' => '#4A5675'] as $m => $dot)
                <button type="button" class="rc-method" data-method="{{ $m }}" aria-pressed="false"><i style="background: {{ $dot }}" aria-hidden="true"></i>{{ $t('sell.'.$m) }}</button>
            @endforeach
        </div>
        <div id="rc-cash">
            <label class="rc-field"><span>{{ $t('sell.given') }}</span>
                <input id="rc-given" class="rc-input rc-input--big rc-num" inputmode="numeric" autocomplete="off" placeholder="UGX"></label>
            <div id="rc-quick" class="rc-chips"></div>
            <div class="rc-bigrow"><span id="rc-change-label">{{ $t('sell.change_due') }}</span><strong id="rc-change" class="rc-big rc-num">—</strong></div>
            <div id="rc-split" hidden>
                <p class="rc-hint" id="rc-split-label"></p>
                <div class="rc-chips" role="group" aria-labelledby="rc-split-label">
                    @foreach (['mtn_momo', 'airtel_money', 'credit'] as $m)
                        <button type="button" class="rc-chip" data-rest="{{ $m }}" aria-pressed="false">{{ $t('sell.'.$m) }}</button>
                    @endforeach
                </div>
            </div>
        </div>
        <div id="rc-customer" hidden>
            <label class="rc-field"><span>{{ $t('sell.customer_name') }}</span>
                <input id="rc-cust-name" class="rc-input" list="rc-cust-list" maxlength="80" autocomplete="off"><datalist id="rc-cust-list"></datalist></label>
            <label class="rc-field"><span>{{ $t('sell.customer_phone') }}</span>
                <input id="rc-cust-phone" class="rc-input rc-num" inputmode="tel" maxlength="20" autocomplete="off">
                <small>{{ $t('sell.customer_hint') }}</small></label>
        </div>
        <fieldset id="rc-rx" class="rc-fieldset" hidden>
            <legend>{{ $t('sell.rx_title') }}</legend>
            <label class="rc-field"><span>{{ $t('sell.rx_prescriber') }}</span>
                <input id="rc-rx-prescriber" class="rc-input" maxlength="120" autocomplete="off"></label>
            <label class="rc-field"><span>{{ $t('sell.rx_facility') }}</span>
                <input id="rc-rx-facility" class="rc-input" maxlength="120" autocomplete="off"></label>
            <label class="rc-field"><span>{{ $t('sell.rx_patient') }}</span>
                <input id="rc-rx-patient" class="rc-input" maxlength="120" autocomplete="off"></label>
            <label class="rc-field"><span>{{ $t('sell.rx_date') }}</span>
                <input id="rc-rx-date" class="rc-input" type="date"></label>
        </fieldset>
        <p id="rc-amr" class="rc-alert rc-alert--info" role="note" hidden>{{ $t('amr.prompt') }}</p>
        <div id="rc-mobile" hidden>
            <label class="rc-field"><span>{{ $t('sell.reference') }}</span>
                <input id="rc-ref" class="rc-input rc-input--big" autocomplete="off" autocapitalize="characters" maxlength="64">
                <small>{{ $t('sell.reference_hint') }}</small></label>
        </div>
    </div>
    <div class="rc-sheet__foot">
        <button type="button" id="rc-complete" class="rc-btn" disabled aria-describedby="rc-complete-why">{{ $t('sell.complete') }}</button>
        <p id="rc-complete-why" class="rc-why"></p>
    </div>
</section>

<section id="rc-done" class="rc-sheet" hidden aria-labelledby="rc-done-title">
    <div class="rc-sheet__body">
        <p class="rc-done__status" id="rc-done-title" aria-live="polite">@include('plugins/rush-care::counter._badge', ['tone' => 'ok', 'text' => $t('sell.saved')])</p>
        <div class="rc-bigrow" id="rc-done-change-row"><span>{{ $t('sell.change_due') }}</span><strong id="rc-done-change" class="rc-big rc-num"></strong></div>
        <div id="rc-receipt"></div>
    </div>
    <div class="rc-sheet__foot">
        <div class="rc-done__actions">
            <button type="button" id="rc-print" class="rc-btn rc-btn--secondary rc-btn--sm">{{ $t('sell.print') }}</button>
            <a id="rc-wa" class="rc-btn rc-btn--secondary rc-btn--sm" href="#" target="_blank" rel="noopener">{{ $t('sell.whatsapp') }}</a>
        </div>
        <button type="button" id="rc-new" class="rc-btn">{{ $t('sell.new_sale') }}</button>
    </div>
</section>

<dialog id="rc-reason" class="rc-dialog" aria-labelledby="rc-reason-title">
    <h2 id="rc-reason-title"></h2>
    <p id="rc-reason-text" class="rc-dialog__reason"></p>
    <button type="button" id="rc-reason-close" class="rc-btn rc-btn--secondary">{{ $t('sell.close') }}</button>
</dialog>
<dialog id="rc-held" class="rc-dialog" aria-labelledby="rc-held-title">
    <h2 id="rc-held-title">{{ $t('sell.held_title') }}</h2>
    <ul id="rc-held-list" class="rc-held"></ul>
    <button type="button" id="rc-held-close" class="rc-btn rc-btn--secondary">{{ $t('sell.close') }}</button>
</dialog>
<div id="rc-toast" class="rc-toast" role="status" hidden></div>
