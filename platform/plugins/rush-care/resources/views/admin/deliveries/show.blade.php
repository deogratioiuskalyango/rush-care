@extends(BaseHelper::getAdminMasterLayoutTemplate())

@section('content')
    @include('plugins/rush-care::admin._flash')
    @php($d = $delivery)

    <div class="row g-3">
        <div class="col-lg-7">
            <x-core::card>
                <x-core::card.header>
                    <x-core::card.title>{{ trans('plugins/rush-care::delivery.order_2', ['code' => $d->order?->code]) }} &nbsp; @include('plugins/rush-care::admin._badge', ['status' => $d->status])</x-core::card.title>
                </x-core::card.header>
                <x-core::card.body>
                    <dl class="row mb-0">
                        <dt class="col-sm-4">{{ trans('plugins/rush-care::delivery.customer') }}</dt><dd class="col-sm-8">{{ $d->recipient_name }} · <a href="tel:{{ $d->recipient_phone }}">{{ $d->recipient_phone }}</a></dd>
                        <dt class="col-sm-4">{{ trans('plugins/rush-care::delivery.address') }}</dt><dd class="col-sm-8">{{ $d->address }}@if ($d->mapUrl())<br><a href="{{ $d->mapUrl() }}" target="_blank" rel="noopener">{{ trans('plugins/rush-care::delivery.open_pin') }}</a>@else<br><span class="text-muted">{{ trans('plugins/rush-care::delivery.no_pin') }}</span>@endif</dd>
                        <dt class="col-sm-4">{{ trans('plugins/rush-care::delivery.zone') }}</dt><dd class="col-sm-8">{{ $d->zone?->name ?? trans('plugins/rush-care::delivery.no_zone_matched_check_the_address') }} @if ($d->zone?->eta_text)<span class="text-muted">· {{ $d->zone->eta_text }}</span>@endif</dd>
                        <dt class="col-sm-4">{{ trans('plugins/rush-care::delivery.delivery_fee') }}</dt><dd class="col-sm-8">{{ format_price($d->fee_ugx) }}</dd>
                        <dt class="col-sm-4">{{ trans('plugins/rush-care::delivery.rider_collects') }}</dt><dd class="col-sm-8"><strong>{{ $d->cod_amount_ugx ? format_price($d->cod_amount_ugx) : trans('plugins/rush-care::delivery.nothing_paid_online') }}</strong></dd>
                        <dt class="col-sm-4">{{ trans('plugins/rush-care::delivery.rider') }}</dt><dd class="col-sm-8">{{ $d->rider ? $d->rider->name . ' · ' . $d->rider->phone : trans('plugins/rush-care::delivery.not_assigned') }}</dd>
                        @if ($d->failed_reason)<dt class="col-sm-4">{{ trans('plugins/rush-care::delivery.not_delivered_because') }}</dt><dd class="col-sm-8 text-danger">{{ $d->failed_reason }}</dd>@endif
                    </dl>
                    @if ($d->order?->products?->isNotEmpty())
                        <hr>
                        <ul class="list-unstyled mb-0">
                            @foreach ($d->order->products as $line)<li>{{ $line->qty }} × {{ $line->product_name }}</li>@endforeach
                        </ul>
                    @endif
                </x-core::card.body>
            </x-core::card>
        </div>

        <div class="col-lg-5">
            <x-core::card>
                <x-core::card.header><x-core::card.title>{{ trans('plugins/rush-care::delivery.next_step') }}</x-core::card.title></x-core::card.header>
                <x-core::card.body>
                    @if (in_array($d->status, ['pending', 'packed', 'failed'], true))
                        <form method="POST" action="{{ route('rush-care.deliveries.assign', $d) }}" class="d-flex gap-2 mb-3">
                            @csrf
                            <label class="visually-hidden" for="rider_id">{{ trans('plugins/rush-care::delivery.rider') }}</label>
                            <select class="form-select" id="rider_id" name="rider_id" required>
                                <option value="">{{ trans('plugins/rush-care::delivery.choose_a_rider') }}</option>
                                @foreach ($riders as $r)<option value="{{ $r->id }}" @selected($r->id === $d->rider_id)>{{ $r->name }}</option>@endforeach
                            </select>
                            <button class="btn btn-outline-primary">{{ trans('plugins/rush-care::delivery.assign') }}</button>
                        </form>
                        @if ($riders->isEmpty())<p class="text-muted small">{{ trans('plugins/rush-care::delivery.no_riders_yet') }} <a href="{{ route('rush-care.riders.index') }}">{{ trans('plugins/rush-care::delivery.add_a_rider') }}</a></p>@endif
                    @endif

                    <div class="d-grid gap-2">
                        @if (in_array($d->status, ['pending', 'failed'], true))
                            <form method="POST" action="{{ route('rush-care.deliveries.status', $d) }}">@csrf<input type="hidden" name="to" value="packed"><button class="btn btn-primary w-100">{{ trans('plugins/rush-care::delivery.mark_packed') }}</button></form>
                        @endif
                        @if ($d->status === 'packed')
                            <form method="POST" action="{{ route('rush-care.deliveries.status', $d) }}">@csrf<input type="hidden" name="to" value="out_for_delivery"><button class="btn btn-primary w-100" @disabled(! $d->rider_id)>{{ trans('plugins/rush-care::delivery.send_out_with_rider') }}</button></form>
                            @unless ($d->rider_id)<p class="text-muted small mb-0">{{ trans('plugins/rush-care::delivery.assign_a_rider_first') }}</p>@endunless
                        @endif
                        @if ($d->status === 'out_for_delivery')
                            <p class="mb-1">{{ trans('plugins/rush-care::delivery.the_rider_confirms_delivery_with_the_4_digit_cod') }}</p>
                            <form method="POST" action="{{ route('rush-care.deliveries.status', $d) }}" class="d-flex gap-2">
                                @csrf<input type="hidden" name="to" value="failed">
                                <label class="visually-hidden" for="fail-note">{{ trans('plugins/rush-care::delivery.reason') }}</label>
                                <input class="form-control" id="fail-note" name="note" placeholder="{{ trans('plugins/rush-care::delivery.why_not_delivered') }}" required maxlength="255">
                                <button class="btn btn-outline-danger">{{ trans('plugins/rush-care::delivery.not_delivered') }}</button>
                            </form>
                            <details class="mt-2">
                                <summary class="text-muted">{{ trans('plugins/rush-care::delivery.customer_can_t_give_the_code') }}</summary>
                                <form method="POST" action="{{ route('rush-care.deliveries.delivered', $d) }}" class="d-flex gap-2 mt-2">
                                    @csrf
                                    <label class="visually-hidden" for="reason">{{ trans('plugins/rush-care::delivery.reason') }}</label>
                                    <input class="form-control" id="reason" name="reason" placeholder="{{ trans('plugins/rush-care::delivery.reason_e_g_phone_off_called_customer') }}" required maxlength="200">
                                    <button class="btn btn-outline-success">{{ trans('plugins/rush-care::delivery.mark_delivered') }}</button>
                                </form>
                            </details>
                        @endif
                        @if (in_array($d->status, ['pending', 'packed', 'failed'], true))
                            <form method="POST" action="{{ route('rush-care.deliveries.status', $d) }}" onsubmit="return confirm('{{ trans('plugins/rush-care::delivery.cancel_this_delivery') }}')">@csrf<input type="hidden" name="to" value="cancelled"><button class="btn btn-link text-danger w-100">{{ trans('plugins/rush-care::delivery.cancel_delivery') }}</button></form>
                        @endif
                        @if (in_array($d->status, ['delivered', 'cancelled'], true))
                            <p class="text-muted mb-0">{{ trans('plugins/rush-care::delivery.nothing_more_to_do') }}</p>
                        @endif
                    </div>
                </x-core::card.body>
            </x-core::card>

            <x-core::card class="mt-3">
                <x-core::card.header><x-core::card.title>{{ trans('plugins/rush-care::delivery.history') }}</x-core::card.title></x-core::card.header>
                <x-core::card.body>
                    <ol class="list-unstyled mb-0">
                        @foreach ($d->events->reverse() as $e)
                            <li class="mb-2">
                                <strong>{{ \Botble\RushCare\Models\Delivery::label($e->status) }}</strong>
                                <span class="text-muted small">· {{ $e->occurred_at->timezone('Africa/Kampala')->format('j M, H:i') }} · {{ $e->actor_type }}</span>
                                @if ($e->note)<div class="small">{{ $e->note }}</div>@endif
                            </li>
                        @endforeach
                    </ol>
                </x-core::card.body>
            </x-core::card>
        </div>
    </div>
@endsection
