@php
    $stage = 0;
    $stopped = false;
    if ($order) {
        $ship = (string) ($order->shipment?->status?->getValue() ?? '');
        $status = (string) $order->status->getValue();
        $stage = match (true) {
            $ship === 'delivered' || $status === 'completed' => 3,
            in_array($ship, ['picking', 'delay_picking', 'picked', 'delivering'], true) => 2,
            in_array($ship, ['approved', 'arrange_shipment', 'ready_to_be_shipped_out'], true) || $status === 'processing' => 1,
            default => 0,
        };
        $stopped = in_array($status, ['canceled', 'returned', 'partial_returned'], true) || in_array($ship, ['canceled', 'not_delivered', 'not_picked'], true);
    }
    $steps = [
        ['cart', __('Order placed')],
        ['stethoscope', __('Checked and packed')],
        ['truck', __('On the way')],
        ['home', __('Delivered')],
    ];
@endphp

<section class="rc-track">
    <div class="rc-track__head">
        <h1 class="rc-h1">{{ __('Track your order') }}</h1>
        <p class="rc-lede">{{ __('Enter your order number and the email or phone you used at checkout.') }}</p>
    </div>

    <div class="rc-track__form">{!! $form->renderForm() !!}</div>

    @if ($order)
        <div class="rc-track__status @if ($stopped) is-stopped @endif" data-rc-reveal>
            <p class="rc-track__code">{{ __('Order :code', ['code' => $order->code]) }}</p>
            @if ($stopped)
                <p class="rc-callout rc-callout--danger">{{ __('This order is :status. Contact us if you have questions.', ['status' => mb_strtolower($order->shipment?->status?->label() ?? $order->status->label())]) }}</p>
            @endif
            <ol class="rc-tracker" style="--stage: {{ $stage }}">
                @foreach ($steps as $i => [$icon, $label])
                    <li @class(['is-done' => $i < $stage, 'is-current' => $i === $stage && ! $stopped])>
                        <span class="rc-tracker__dot">{!! Theme::partial('icon', ['name' => $i < $stage ? 'check' : $icon, 'size' => 20]) !!}</span>
                        <span class="rc-tracker__label">{{ $label }}</span>
                    </li>
                @endforeach
            </ol>
        </div>
    @endif

    <div class="rc-track__detail">
        @include(EcommerceHelper::viewPath('includes.order-tracking-detail'))
    </div>
</section>
