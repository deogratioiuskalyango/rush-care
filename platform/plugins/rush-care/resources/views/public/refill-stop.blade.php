@php($rt = fn (string $k) => trans('plugins/rush-care::storefront.refill.'.$k))
<div class="container-xl rc-refill rc-refill--page">
    <h1 class="rc-refill__h">{{ $rt('stop_title') }}</h1>
    @if ($done)
        <p class="rc-refill__ok" role="status">{{ $rt($done) }}</p>
    @else
        <p>{{ $rt('stop_lead') }}</p>
        <form method="POST">@csrf<button class="rc-btn rc-btn--primary">{{ $rt('stop_button') }}</button></form>
    @endif
</div>
