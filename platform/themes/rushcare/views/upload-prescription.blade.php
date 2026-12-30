@php
    Theme::layout('full-width');
    Theme::setTitle(__('Upload prescription'));
    $wa = rc_whatsapp_url(__('Hello Rush Care, I am sending my prescription. My name is … and I am in … (area).'));
    $email = rc_store('email');
@endphp
{!! Theme::partial('page-hero', [
    'title' => __('Order with a prescription'),
    'lede' => __('Send a clear photo of your prescription. A pharmacist checks it, calls you with the price and prepares your order.'),
    'crumbs' => [
        ['label' => __('Home'), 'url' => BaseHelper::getHomepageUrl()],
        ['label' => __('Upload prescription'), 'url' => route('public.rushcare.prescription')],
    ],
]) !!}
<section class="rc-section rc-section--tight">
    <div class="container-xl rc-rx">
        <div class="rc-rx__send">
            @php $rt = fn ($k, $r = []) => trans('plugins/rush-care::storefront.rx.'.$k, $r); @endphp
            @if (session('rc_rx_reference'))
                <p class="rc-alert rc-alert--ok" role="status">{{ $rt('sent', ['ref' => session('rc_rx_reference')]) }}</p>
            @endif
            <form class="rc-rxform" method="POST" action="{{ route('rush-care.prescription.store') }}" enctype="multipart/form-data">
                @csrf
                <h2 class="rc-h3">{{ $rt('form_title') }}</h2>
                @if ($errors->any())
                    <div class="rc-alert rc-alert--error" role="alert"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
                @endif
                <label class="rc-rxform__label" for="rx-photo">{{ $rt('photo') }}</label>
                <input class="rc-rxform__input" id="rx-photo" name="photo" type="file" accept="image/jpeg,image/png" capture="environment" required aria-describedby="rx-photo-hint">
                <p class="rc-rxform__hint" id="rx-photo-hint">{{ $rt('photo_hint') }}</p>
                <label class="rc-rxform__label" for="rx-name">{{ $rt('name') }}</label>
                <input class="rc-rxform__input" id="rx-name" name="name" maxlength="80" autocomplete="name" required value="{{ old('name') }}">
                <label class="rc-rxform__label" for="rx-phone">{{ $rt('phone') }}</label>
                <input class="rc-rxform__input" id="rx-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="07XX XXX XXX" required value="{{ old('phone') }}" aria-describedby="rx-phone-hint">
                <p class="rc-rxform__hint" id="rx-phone-hint">{{ $rt('phone_hint') }}</p>
                <label class="rc-rxform__label" for="rx-area">{{ $rt('area') }}</label>
                <input class="rc-rxform__input" id="rx-area" name="area" maxlength="120" autocomplete="address-level2" value="{{ old('area') }}">
                <label class="rc-rxform__label" for="rx-note">{{ $rt('note') }}</label>
                <textarea class="rc-rxform__input" id="rx-note" name="note" rows="2" maxlength="500">{{ old('note') }}</textarea>
                <label class="rc-rxform__consent"><input type="checkbox" name="consent" value="1" required @checked(old('consent'))> <span>{!! str_replace('privacy notice', '<a href="'.e(url('privacy-notice')).'">privacy notice</a>', e($rt('consent'))) !!}</span></label>
                <button class="rc-btn rc-btn--primary rc-btn--lg rc-btn--block" type="submit">{!! Theme::partial('icon', ['name' => 'upload', 'size' => 20]) !!} {{ $rt('submit') }}</button>
            </form>
            <div class="rc-rx__drop" data-rc-reveal>
                {!! Theme::partial('icon', ['name' => 'upload', 'size' => 44]) !!}
                <h2 class="rc-h3">{{ __('Or send it another way') }}</h2>
                <p>{{ __('Take a photo in good light. Make sure the doctor’s name, date, medicines and stamp are readable.') }}</p>
                <div class="rc-rx__ctas">
                    @if ($wa)
                        <a class="rc-btn rc-btn--primary rc-btn--lg rc-btn--block" href="{{ $wa }}" target="_blank" rel="noopener">{!! Theme::partial('icon', ['name' => 'chat', 'size' => 20]) !!} {{ __('Send on WhatsApp') }}</a>
                    @endif
                    @if ($email)
                        <a class="rc-btn rc-btn--ghost rc-btn--lg rc-btn--block" href="mailto:{{ $email }}?subject={{ rawurlencode(__('Prescription order')) }}">{{ __('Send by email') }}</a>
                    @endif
                    @if (! $wa && ! $email)
                        <p class="rc-muted">{{ rc_setup_hint(__('Add the WhatsApp number or email in Admin → Appearance → Theme options → Store details to turn this on.'), __('Online prescription sending is not open yet. Bring your prescription to the pharmacy, or call us.')) }}</p>
                    @endif
                </div>
                <p class="rc-rx__privacy">{!! Theme::partial('icon', ['name' => 'shield', 'size' => 16]) !!} {{ __('Only our pharmacists see your prescription. We use it to fill your order and keep it as the law requires.') }}</p>
            </div>
        </div>
        <ol class="rc-rx__how">
            <li data-rc-reveal><span>1</span><div><strong>{{ __('Send the photo') }}</strong><p>{{ __('Include your name and delivery area.') }}</p></div></li>
            <li data-rc-reveal><span>2</span><div><strong>{{ __('Pharmacist checks') }}</strong><p>{{ __('We confirm the medicines, quantities and the price with you by phone.') }}</p></div></li>
            <li data-rc-reveal><span>3</span><div><strong>{{ __('Pay and receive') }}</strong><p>{{ __('Pay by mobile money or on delivery. Keep the original prescription; the rider may ask to see it.') }}</p></div></li>
        </ol>
        <div class="rc-rx__note">
            <h2 class="rc-h3">{{ __('Good to know') }}</h2>
            <ul class="rc-ticks">
                <li>{{ __('Prescription-only medicines are dispensed only against a valid prescription.') }}</li>
                <li>{{ __('Products marked “Prescription needed” can go in your cart. Upload the prescription here before you check out; a pharmacist checks it before dispatch.') }}</li>
                <li>{{ __('If something on the prescription is unclear, we call you or your doctor before dispensing.') }}</li>
            </ul>
        </div>
    </div>
</section>
