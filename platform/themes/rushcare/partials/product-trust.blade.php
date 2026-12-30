{{-- Under the product description: storage, NDA number and a pharmacist on WhatsApp. Facts come from the
     Rush Care master list through Website stock; nothing shows when a product is not linked. --}}
@php
    $rcFacts = class_exists(\Botble\RushCare\Services\StorefrontStock::class)
        ? app(\Botble\RushCare\Services\StorefrontStock::class)->facts((int) $product->id)
        : ['nda_reg_no' => null, 'cold_chain' => false];
    $rcAsk = rc_whatsapp_url(__('Hello Rush Care, I have a question about :name.', ['name' => $product->name]));
@endphp
@if ($rcFacts['cold_chain'] || $rcFacts['nda_reg_no'] || $rcAsk)
    <div class="rc-pfacts">
        @if ($rcFacts['cold_chain'])
            <p class="rc-pfacts__cold">{!! Theme::partial('icon', ['name' => 'snow', 'size' => 18]) !!} <span><strong>{{ __('Keep cold') }}</strong> {{ __('Store at 2–8 °C. We deliver it only where we can keep it cold.') }}</span></p>
        @endif
        @if ($rcFacts['nda_reg_no'])
            <p class="rc-pfacts__reg">{{ __('NDA reg. no.') }} <span>{{ $rcFacts['nda_reg_no'] }}</span></p>
        @endif
        @if ($rcAsk)
            <a class="rc-btn rc-btn--ghost" href="{{ $rcAsk }}" target="_blank" rel="noopener">{!! Theme::partial('icon', ['name' => 'chat', 'size' => 18]) !!} {{ __('Ask a pharmacist') }}</a>
        @endif
    </div>
@endif
