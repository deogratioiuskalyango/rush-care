@extends(BaseHelper::getAdminMasterLayoutTemplate())

@section('content')
    @include('plugins/rush-care::admin._flash')
    <p class="text-muted">{{ __('Medicines every shop can add. A drug shop can only sell a product once a pharmacist has set its class here and ticked "I checked this".') }}</p>

    <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
        <form method="GET" class="d-flex gap-2" role="search">
            <label class="visually-hidden" for="mp-q">{{ __('Search') }}</label>
            <input class="form-control" id="mp-q" name="q" value="{{ $q }}" placeholder="{{ __('Name or generic name') }}">
            @if ($show)<input type="hidden" name="show" value="{{ $show }}">@endif
            <button class="btn btn-outline-secondary">{{ __('Search') }}</button>
        </form>
        <a class="btn {{ $show === 'review' ? 'btn-secondary' : 'btn-outline-secondary' }}" href="{{ route('rush-care.products.index', $show === 'review' ? [] : ['show' => 'review']) }}">{{ __('Needs check') }} ({{ $toReview }})</a>
        <a class="btn btn-primary ms-auto" href="{{ route('rush-care.products.create') }}">{{ __('Add product') }}</a>
    </div>

    <x-core::card>
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead><tr><th>{{ __('Product') }}</th><th>{{ __('Class') }}</th><th>{{ __('Packs') }}</th><th>{{ __('Check') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($products as $p)
                    <tr>
                        <td>{{ $p->name }}@if ($p->generic_name)<div class="small text-muted">{{ $p->generic_name }} {{ $p->strength }}</div>@endif</td>
                        <td>{{ $p->drug_class === 'NON_MEDICINE' ? __('Not a medicine') : $p->drug_class }}@if ($p->is_antimicrobial) <span class="badge bg-purple-lt">{{ __('Antimicrobial') }}</span>@endif</td>
                        <td class="small">{{ $p->packUnits->map(fn ($u) => $u->name.' '.$u->base_units)->implode(', ') ?: '—' }}</td>
                        <td>@if ($p->reviewed_at)<span class="badge bg-success text-success-fg">{{ __('Checked :date', ['date' => $p->reviewed_at->format('j M Y')]) }}</span>@else<span class="badge bg-warning text-warning-fg">{{ __('Needs check') }}</span>@endif</td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('rush-care.products.edit', $p) }}">{{ __('Edit') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center py-4">
                        <p class="text-muted">{{ $q !== '' ? __('Nothing matches ":q".', ['q' => $q]) : __('The master list is empty.') }}</p>
                        @if ($q === '')<form method="POST" action="{{ route('rush-care.products.seed') }}">@csrf<button class="btn btn-primary">{{ __('Add the starter list (50 items)') }}</button></form>@endif
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-core::card>
    <div class="mt-3">{{ $products->links() }}</div>
@endsection
