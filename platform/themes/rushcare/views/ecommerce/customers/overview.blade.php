{{-- Replaces E-commerce's IRON client-portal overview (ATM fleet, incidents, iron_time()). --}}
@extends(EcommerceHelper::viewPath('customers.master'))

@section('title', __('My account'))

@section('content')
    @php
        $customer = auth('customer')->user();
        $recent = $customer->orders()->latest()->limit(3)->get();
    @endphp
    <h2 class="h4 mb-3">{{ __('Hello, :name', ['name' => $customer->name]) }}</h2>
    <div class="row g-2 mb-4">
        @foreach ([
            ['box', __('My orders'), route('customer.orders')],
            ['pin', __('Delivery addresses'), route('customer.address')],
            ['user', __('Account details'), route('customer.edit-account')],
            ['truck', __('Track an order'), route('public.orders.tracking')],
        ] as [$icon, $label, $url])
            <div class="col-6 col-md-3">
                <a class="rc-card p-3 flex-row align-items-center gap-2 text-decoration-none" href="{{ $url }}">
                    {!! Theme::partial('icon', ['name' => $icon, 'size' => 22]) !!} <span class="fw-semibold">{{ $label }}</span>
                </a>
            </div>
        @endforeach
    </div>

    <h3 class="h5">{{ __('Recent orders') }}</h3>
    @forelse ($recent as $order)
        <a class="d-flex flex-wrap justify-content-between gap-2 border rounded-3 p-3 mb-2 text-decoration-none" href="{{ route('customer.orders.view', $order->id) }}">
            <span class="fw-semibold">{{ $order->code }}</span>
            <span>{{ $order->created_at->timezone('Africa/Kampala')->format('j M Y') }}</span>
            <span>{{ format_price($order->amount) }}</span>
            <span>{{ $order->status->label() }}</span>
        </a>
    @empty
        <p>{{ __('No orders yet.') }} <a href="{{ route('public.products') }}">{{ __('Start shopping') }}</a></p>
    @endforelse
@endsection
