@php
    Theme::layout('full-width');
    Theme::setTitle(__('Contact us'));
@endphp
{!! Theme::partial('page-hero', [
    'title' => __('Contact us'),
    'lede' => __('Questions about a medicine, an order or a delivery? Our team is here to help.'),
    'crumbs' => [
        ['label' => __('Home'), 'url' => BaseHelper::getHomepageUrl()],
        ['label' => __('Contact us'), 'url' => route('public.rushcare.contact')],
    ],
]) !!}
<section class="rc-section rc-section--tight">
    <div class="container-xl rc-contact">
        <div class="rc-contact__cards">
            @if (rc_store('phone'))
                <a class="rc-contact__card" href="tel:{{ preg_replace('/[^\d+]/', '', rc_store('phone')) }}" data-rc-reveal>{!! Theme::partial('icon', ['name' => 'phone', 'size' => 26]) !!}<strong>{{ __('Call us') }}</strong><span>{{ rc_store('phone') }}</span></a>
            @endif
            @if (rc_whatsapp_url())
                <a class="rc-contact__card" href="{{ rc_whatsapp_url(__('Hello Rush Care')) }}" target="_blank" rel="noopener" data-rc-reveal>{!! Theme::partial('icon', ['name' => 'chat', 'size' => 26]) !!}<strong>{{ __('WhatsApp') }}</strong><span>{{ __('Chat with a pharmacist') }}</span></a>
            @endif
            @if (rc_store('address'))
                <div class="rc-contact__card" data-rc-reveal>{!! Theme::partial('icon', ['name' => 'pin', 'size' => 26]) !!}<strong>{{ __('Visit the pharmacy') }}</strong><span>{{ rc_store('address') }}</span>@if (rc_store('hours'))<span>{{ rc_store('hours') }}</span>@endif</div>
            @endif
            @if (! rc_store('phone') && ! rc_whatsapp_url() && ! rc_store('address'))
                <div class="rc-empty"><p>{{ rc_setup_hint(__('Add the phone, WhatsApp and address in Admin → Appearance → Theme options → Store details.'), __('Our contact details are being updated. Please use the form on this page.')) }}</p></div>
            @endif
        </div>
        <div class="rc-contact__form">
            <h2 class="rc-h3">{{ __('Send us a message') }}</h2>
            <p class="rc-muted">{{ __('Please don’t include medical history here. For a prescription, use Upload prescription.') }}</p>
            @if (is_plugin_active('contact'))
                {!! do_shortcode('[contact-form][/contact-form]') !!}
            @else
                <div class="rc-empty"><p>{{ rc_setup_hint(__('The contact form is off. Turn on the Contact plugin in Admin → Plugins.'), __('The contact form is not available right now. Please visit or call the pharmacy.')) }}</p></div>
            @endif
        </div>
    </div>
</section>
