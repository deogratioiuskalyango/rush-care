@extends(BaseHelper::getAdminMasterLayoutTemplate())

@section('content')
    @include('plugins/rush-care::admin._flash')

    @if ($link = session('rc_link'))
        <div class="alert alert-info">
            <p class="mb-1"><strong>{{ trans('plugins/rush-care::delivery.private_link_for', ['name' => $link[0]]) }}</strong> · {{ trans('plugins/rush-care::delivery.send_it_to_the_rider_on_whatsapp_it_is_shown_onl') }}</p>
            <code class="user-select-all d-block p-2 bg-white rounded">{{ $link[1] }}</code>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-8">
            <x-core::card>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead><tr><th>{{ trans('plugins/rush-care::delivery.rider') }}</th><th>{{ trans('plugins/rush-care::delivery.phone') }}</th><th>{{ trans('plugins/rush-care::delivery.on_the_road') }}</th><th>{{ trans('plugins/rush-care::delivery.status') }}</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($riders as $r)
                                <tr>
                                    <td>{{ $r->name }}</td>
                                    <td><a href="tel:{{ $r->phone }}">{{ $r->phone }}</a></td>
                                    <td>{{ $r->open_count }}</td>
                                    <td>{!! $r->active ? '<span class="badge bg-success text-success-fg">' . e(trans('plugins/rush-care::delivery.active')) . '</span>' : '<span class="badge bg-secondary text-secondary-fg">' . e(trans('plugins/rush-care::delivery.off')) . '</span>' !!}</td>
                                    <td class="text-end text-nowrap">
                                        <form class="d-inline" method="POST" action="{{ route('rush-care.riders.link', $r) }}">@csrf<button class="btn btn-sm btn-outline-primary">{{ trans('plugins/rush-care::delivery.new_link') }}</button></form>
                                        <form class="d-inline" method="POST" action="{{ route('rush-care.riders.toggle', $r) }}">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $r->active ? trans('plugins/rush-care::delivery.switch_off') : trans('plugins/rush-care::delivery.switch_on') }}</button></form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-4">{{ trans('plugins/rush-care::delivery.no_riders_yet_add_your_first_rider_on_the_right') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-core::card>
        </div>
        <div class="col-lg-4">
            <x-core::card>
                <x-core::card.header><x-core::card.title>{{ trans('plugins/rush-care::delivery.add_a_rider') }}</x-core::card.title></x-core::card.header>
                <x-core::card.body>
                    <form method="POST" action="{{ route('rush-care.riders.store') }}">
                        @csrf
                        <div class="mb-3"><label class="form-label" for="r-name">{{ trans('plugins/rush-care::delivery.name') }}</label><input class="form-control" id="r-name" name="name" required maxlength="120" value="{{ old('name') }}"></div>
                        <div class="mb-3"><label class="form-label" for="r-phone">{{ trans('plugins/rush-care::delivery.phone') }}</label><input class="form-control" id="r-phone" name="phone" required placeholder="+256 7XX XXX XXX" value="{{ old('phone') }}"></div>
                        <button class="btn btn-primary w-100">{{ trans('plugins/rush-care::delivery.add_rider') }}</button>
                    </form>
                </x-core::card.body>
            </x-core::card>
        </div>
    </div>
@endsection
