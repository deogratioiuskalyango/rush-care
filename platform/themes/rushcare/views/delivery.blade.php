@php
    Theme::layout('full-width');
    Theme::setTitle(__('Delivery'));
    $zones = is_plugin_active('ecommerce')
        ? \Botble\Ecommerce\Models\Shipping::query()->with(['rules' => fn ($q) => $q->orderBy('price'), 'rules.items'])->get()
        : collect();
@endphp
{!! Theme::partial('page-hero', [
    'title' => __('Delivery areas and fees'),
    'lede' => rc_store('delivery_promise'),
    'crumbs' => [
        ['label' => __('Home'), 'url' => BaseHelper::getHomepageUrl()],
        ['label' => __('Delivery'), 'url' => route('public.rushcare.delivery')],
    ],
]) !!}
<section class="rc-section rc-section--tight">
    <div class="container-xl">
        <ol class="rc-steps" data-rc-steps>
            <li class="rc-step"><span class="rc-step__icon">{!! Theme::partial('icon', ['name' => 'cart', 'size' => 26]) !!}</span><strong>{{ __('Order placed') }}</strong><span>{{ __('You get an order number by email or SMS') }}</span></li>
            <li class="rc-step"><span class="rc-step__icon">{!! Theme::partial('icon', ['name' => 'stethoscope', 'size' => 26]) !!}</span><strong>{{ __('Checked') }}</strong><span>{{ __('Pharmacist confirms items and any prescription') }}</span></li>
            <li class="rc-step"><span class="rc-step__icon">{!! Theme::partial('icon', ['name' => 'box', 'size' => 26]) !!}</span><strong>{{ __('Dispatched') }}</strong><span>{{ __('A rider picks up your sealed package') }}</span></li>
            <li class="rc-step"><span class="rc-step__icon">{!! Theme::partial('icon', ['name' => 'truck', 'size' => 26]) !!}</span><strong>{{ __('Delivered') }}</strong><span>{{ __('Give the rider the 4-digit code we text you') }}</span></li>
        </ol>

        <h2 class="rc-h2 rc-mt">{{ __('Where we deliver') }}</h2>
        @if (rc_store('delivery_area'))<p class="rc-lede">{{ rc_store('delivery_area') }}</p>@endif
        @if (rc_store('free_delivery_from'))
            <p class="rc-callout">{!! Theme::partial('icon', ['name' => 'tag', 'size' => 18]) !!} {{ __('Free delivery on orders from :amount', ['amount' => format_price((int) preg_replace('/\D/', '', rc_store('free_delivery_from')))]) }}</p>
        @endif

        @if ($zones->flatMap->rules->isNotEmpty())
            <div class="rc-table-wrap">
                <table class="rc-table">
                    <thead><tr><th scope="col">{{ __('Area / option') }}</th><th scope="col">{{ __('Applies to') }}</th><th scope="col" class="rc-num">{{ __('Fee') }}</th></tr></thead>
                    <tbody>
                        @foreach ($zones as $zone)
                            @foreach ($zone->rules as $rule)
                                @php
                                    $applies = match ((string) $rule->type?->getValue()) {
                                        'based_on_price' => $rule->to
                                            ? __('Orders :from – :to', ['from' => format_price($rule->from), 'to' => format_price($rule->to)])
                                            : __('Orders from :from', ['from' => format_price($rule->from)]),
                                        'based_on_weight' => __(':from – :to kg', ['from' => $rule->from, 'to' => $rule->to ?: '…']),
                                        default => $zone->title,
                                    };
                                @endphp
                                <tr>
                                    <th scope="row">{{ $rule->name }}</th>
                                    <td>{{ $applies }}</td>
                                    <td class="rc-num">{{ (float) $rule->price > 0 ? format_price($rule->price) : __('Free') }}</td>
                                </tr>
                                @foreach ($rule->items->where('is_enabled', true) as $item)
                                    <tr class="rc-table__sub">
                                        <th scope="row">↳ {{ $item->city_name ?? $item->city ?? $item->state_name ?? $item->state }}</th>
                                        <td>{{ __('Area adjustment') }}</td>
                                        <td class="rc-num">{{ (float) $item->adjustment_price >= 0 ? '+' : '−' }} {{ format_price(abs((float) $item->adjustment_price)) }}</td>
                                    </tr>
                                @endforeach
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="rc-muted">{{ __('The exact fee for your address shows at checkout before you pay.') }}</p>
        @else
            <div class="rc-empty"><p>{{ rc_setup_hint(__('Delivery fees aren’t set up yet. Add them in Admin → Ecommerce → Settings → Shipping, or run the store seeder.'), __('The delivery fee for your address shows at checkout, before you pay.')) }}</p></div>
        @endif
    </div>
</section>
