@extends(BaseHelper::getAdminMasterLayoutTemplate())

@php $t = fn ($k, $r = []) => trans('plugins/rush-care::storefront.rx.admin.'.$k, $r); @endphp

@section('content')
    @include('plugins/rush-care::admin._flash')

    <nav class="mb-3 d-flex gap-2 flex-wrap" aria-label="{{ $t('title') }}">
        @foreach (['received', 'checked', 'rejected'] as $s)
            <a href="{{ route('rush-care.prescriptions.index', ['status' => $s]) }}" class="btn {{ $status === $s ? 'btn-primary' : 'btn-outline-secondary' }}" @if ($status === $s) aria-current="page" @endif>{{ $t($s) }}</a>
        @endforeach
    </nav>

    <x-core::card>
        @if ($prescriptions->isEmpty())
            <x-core::card.body><p class="text-muted mb-0">{{ $t('empty') }}</p></x-core::card.body>
        @else
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead><tr><th>{{ $t('reference') }}</th><th>{{ $t('customer') }}</th><th>{{ $t('sent_at') }}</th><th>{{ $t('order') }}</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($prescriptions as $rx)
                        <tr>
                            <td class="text-nowrap fw-semibold">{{ $rx->reference }}</td>
                            <td>{{ $rx->name }}<br><a href="tel:{{ preg_replace('/[^\d+]/', '', $rx->phone) }}">{{ $rx->phone }}</a>@if ($rx->area)<br><span class="text-muted">{{ $rx->area }}</span>@endif
                                @if ($rx->note)<div class="text-muted small mt-1">{{ $rx->note }}</div>@endif</td>
                            <td class="text-nowrap">{{ $rx->created_at->timezone('Africa/Kampala')->format('j M Y, H:i') }}</td>
                            <td>@if ($rx->ec_order_id)<a href="{{ route('orders.edit', $rx->ec_order_id) }}">#{{ $rx->ec_order_id }}</a>@else<span class="text-muted">{{ $t('no_order') }}</span>@endif</td>
                            <td style="min-width: 260px">
                                <a class="btn btn-outline-primary btn-sm mb-2" href="{{ route('rush-care.prescriptions.photo', $rx->id) }}" target="_blank" rel="noopener" title="{{ $t('photo_logged') }}">{{ $t('photo') }}</a>
                                @if ($rx->status === 'received')
                                    <form method="POST" action="{{ route('rush-care.prescriptions.review', $rx->id) }}" class="d-grid gap-2">
                                        @csrf
                                        <label class="visually-hidden" for="rn-{{ $rx->id }}">{{ $t('reject_reason') }}</label>
                                        <input class="form-control form-control-sm" id="rn-{{ $rx->id }}" name="review_note" maxlength="300" placeholder="{{ $t('reject_reason') }}">
                                        <div class="d-flex gap-2">
                                            <button class="btn btn-success btn-sm" name="status" value="checked">{{ $t('mark_checked') }}</button>
                                            <button class="btn btn-outline-danger btn-sm" name="status" value="rejected">{{ $t('reject') }}</button>
                                        </div>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <x-core::card.footer>{{ $prescriptions->links() }}</x-core::card.footer>
        @endif
    </x-core::card>
@endsection
