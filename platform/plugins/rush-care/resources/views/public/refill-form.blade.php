{{-- Thank-you page: opt-in reorder reminder. Signed action, so the order id can't be swapped. --}}
@php($rt = fn (string $k, array $r = []) => trans('plugins/rush-care::storefront.refill.'.$k, $r))
<section class="rc-refill" aria-labelledby="rc-refill-h">
    <h3 id="rc-refill-h" class="rc-refill__h">{{ $rt('title') }}</h3>
    @if (session('rc_refill_ok'))
        <p class="rc-refill__ok" role="status">{{ session('rc_refill_ok') }}</p>
    @else
        <p class="rc-refill__lead">{{ $rt('lead') }}</p>
        <form method="POST" action="{{ $action }}" class="rc-refill__form" novalidate>
            @csrf
            <fieldset class="rc-refill__when">
                <legend>{{ $rt('when') }}</legend>
                @foreach (trans('plugins/rush-care::storefront.refill.days') as $days => $label)
                    <label><input type="radio" name="days" value="{{ $days }}" @checked((int) old('days', 30) === $days)> {{ $label }}</label>
                @endforeach
            </fieldset>
            <label class="rc-refill__label" for="rc-refill-phone">{{ $rt('phone') }}</label>
            <input class="rc-refill__input" id="rc-refill-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" required maxlength="20"
                value="{{ old('phone', $phone) }}" @error('phone') aria-invalid="true" aria-describedby="rc-refill-phone-err" @enderror>
            @error('phone')<p class="rc-refill__err" id="rc-refill-phone-err">{{ $message }}</p>@enderror
            <label class="rc-refill__consent"><input type="checkbox" name="consent" value="1" required @error('consent') aria-invalid="true" aria-describedby="rc-refill-consent-err" @enderror> {{ $rt('consent', ['shop' => $shop]) }}</label>
            @error('consent')<p class="rc-refill__err" id="rc-refill-consent-err">{{ $message }}</p>@enderror
            <button class="rc-btn rc-btn--primary">{{ $rt('submit') }}</button>
        </form>
    @endif
</section>
