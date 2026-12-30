@extends(BaseHelper::getAdminMasterLayoutTemplate())

@section('content')
    @include('plugins/rush-care::admin._flash')
    <p class="text-muted">{{ __('When a customer searches a brand name, the website searches the generic name instead and tells them. Only pairs a pharmacist has checked are used.') }}</p>

    <div class="row g-3">
        <div class="col-lg-8">
            <x-core::card>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead><tr><th>{{ __('Customer types') }}</th><th>{{ __('Website searches') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($synonyms as $s)
                                <tr>
                                    <td>{{ $s->term }}</td>
                                    <td>{{ $s->generic }}</td>
                                    <td>
                                        @if ($s->reviewed_at)
                                            <span class="badge bg-success text-success-fg">{{ __('Checked') }}</span>
                                        @else
                                            <span class="badge bg-warning text-warning-fg">{{ __('Needs pharmacist check') }}</span>
                                        @endif
                                    </td>
                                    <td class="text-end text-nowrap">
                                        @unless ($s->reviewed_at)
                                            <form class="d-inline" method="POST" action="{{ route('rush-care.synonyms.review', $s) }}">@csrf<button class="btn btn-sm btn-outline-primary" title="{{ __('I am a pharmacist and :term is :generic', ['term' => $s->term, 'generic' => $s->generic]) }}">{{ __('I checked this') }}</button></form>
                                        @endunless
                                        <form class="d-inline" method="POST" action="{{ route('rush-care.synonyms.destroy', $s) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-secondary">{{ __('Remove') }}</button></form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center py-4">
                                    <p class="text-muted">{{ __('No search names yet.') }}</p>
                                    <form method="POST" action="{{ route('rush-care.synonyms.seed') }}">@csrf<button class="btn btn-primary">{{ __('Add common brand names') }}</button></form>
                                </td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-core::card>
        </div>
        <div class="col-lg-4">
            <x-core::card>
                <x-core::card.header><x-core::card.title>{{ __('Add a search name') }}</x-core::card.title></x-core::card.header>
                <x-core::card.body>
                    <form method="POST" action="{{ route('rush-care.synonyms.store') }}">
                        @csrf
                        <div class="mb-3"><label class="form-label" for="s-term">{{ __('Brand name customers type') }}</label><input class="form-control" id="s-term" name="term" required maxlength="80" value="{{ old('term') }}" placeholder="Panadol"></div>
                        <div class="mb-3"><label class="form-label" for="s-generic">{{ __('Generic name to search') }}</label><input class="form-control" id="s-generic" name="generic" required maxlength="120" value="{{ old('generic') }}" placeholder="paracetamol"></div>
                        <label class="form-check mb-3"><input type="hidden" name="reviewed" value="0"><input class="form-check-input" type="checkbox" name="reviewed" value="1"><span class="form-check-label">{{ __('I am a pharmacist and checked this pair') }}</span></label>
                        <button class="btn btn-primary w-100">{{ __('Add') }}</button>
                    </form>
                </x-core::card.body>
            </x-core::card>
        </div>
    </div>
@endsection
