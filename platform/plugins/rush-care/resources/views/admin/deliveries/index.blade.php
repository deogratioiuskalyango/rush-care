@extends(BaseHelper::getAdminMasterLayoutTemplate())

@section('content')
    @include('plugins/rush-care::admin._flash')

    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('rush-care.deliveries.index') }}" @class(['btn', 'btn-primary' => ! $status, 'btn-outline-secondary' => $status])>{{ trans('plugins/rush-care::delivery.all') }} ({{ $counts->sum() }})</a>
        @foreach ($statuses as $s)
            <a href="{{ route('rush-care.deliveries.index', ['status' => $s]) }}" @class(['btn', 'btn-primary' => $status === $s, 'btn-outline-secondary' => $status !== $s])>
                {{ \Botble\RushCare\Models\Delivery::label($s) }} ({{ $counts[$s] ?? 0 }})
            </a>
        @endforeach
    </div>

    @if ($missing > 0)
        <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span>{{ trans_choice(':count order has no delivery yet (placed before deliveries were switched on).|:count orders have no delivery yet (placed before deliveries were switched on).', $missing, ['count' => $missing]) }}</span>
            <form method="POST" action="{{ route('rush-care.deliveries.sync') }}">@csrf<button class="btn btn-warning">{{ trans('plugins/rush-care::delivery.create_them') }}</button></form>
        </div>
    @endif

    <x-core::card>
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead><tr><th>{{ trans('plugins/rush-care::delivery.order') }}</th><th>{{ trans('plugins/rush-care::delivery.customer') }}</th><th>{{ trans('plugins/rush-care::delivery.area') }}</th><th>{{ trans('plugins/rush-care::delivery.rider') }}</th><th class="text-end">{{ trans('plugins/rush-care::delivery.collect_cash') }}</th><th>{{ trans('plugins/rush-care::delivery.status') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($list as $d)
                        <tr>
                            <td><strong>{{ $d->order?->code }}</strong><div class="text-muted small">{{ $d->created_at->timezone('Africa/Kampala')->format('j M, H:i') }}</div></td>
                            <td>{{ $d->recipient_name }}<div class="text-muted small">{{ $d->recipient_phone }}</div></td>
                            <td>{{ $d->zone?->name ?? trans('plugins/rush-care::delivery.no_zone_matched') }}<div class="text-muted small text-truncate" style="max-width: 240px">{{ $d->address }}</div></td>
                            <td>{{ $d->rider?->name ?? '—' }}</td>
                            <td class="text-end" style="font-variant-numeric: tabular-nums">{{ $d->cod_amount_ugx ? format_price($d->cod_amount_ugx) : trans('plugins/rush-care::delivery.paid') }}</td>
                            <td>@include('plugins/rush-care::admin._badge', ['status' => $d->status])</td>
                            <td><a class="btn btn-sm btn-outline-primary" href="{{ route('rush-care.deliveries.show', $d) }}">{{ trans('plugins/rush-care::delivery.open') }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">{{ trans('plugins/rush-care::delivery.no_deliveries_yet_they_appear_here_as_soon_as_a') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($list->hasPages())<x-core::card.footer>{{ $list->links() }}</x-core::card.footer>@endif
    </x-core::card>
@endsection
