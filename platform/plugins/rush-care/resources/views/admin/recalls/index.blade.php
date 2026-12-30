@extends(BaseHelper::getAdminMasterLayoutTemplate())

@section('content')
    @include('plugins/rush-care::admin._flash')
    <p class="text-muted">{{ __('Enter a recall from the NDA notice. Every shop holding these batches is blocked from selling them, online and offline, and the owner gets a message.') }}</p>

    <div class="row g-4">
        <div class="col-lg-5">
            <x-core::card>
                <x-core::card.body>
                    <form method="POST" action="{{ route('rush-care.recalls.store') }}">
                        @csrf
                        <div class="mb-3"><label class="form-label" for="r-product">{{ __('Product (master list)') }}</label>
                            <select class="form-select" id="r-product" name="product_id" required>
                                <option value="">{{ __('Choose…') }}</option>
                                @foreach ($products as $p)<option value="{{ $p->id }}" @selected(old('product_id') === $p->id)>{{ $p->name }} {{ $p->strength }}</option>@endforeach
                            </select></div>
                        <div class="mb-3"><label class="form-label" for="r-batches">{{ __('Batch numbers') }}</label>
                            <textarea class="form-control" id="r-batches" name="batch_nos" rows="3" required maxlength="2000" aria-describedby="r-batches-hint">{{ old('batch_nos') }}</textarea>
                            <div class="form-hint" id="r-batches-hint">{{ __('Exactly as printed on the pack. Separate with commas or new lines.') }}</div></div>
                        <div class="mb-3"><label class="form-label" for="r-url">{{ __('NDA notice link') }}</label>
                            <input class="form-control" id="r-url" name="source_url" type="url" required maxlength="500" placeholder="https://" value="{{ old('source_url') }}"></div>
                        <div class="mb-3"><label class="form-label" for="r-date">{{ __('Date of the notice') }}</label>
                            <input class="form-control" id="r-date" name="issued_on" type="date" required value="{{ old('issued_on', now('Africa/Kampala')->toDateString()) }}"></div>
                        <div class="mb-3"><label class="form-label" for="r-note">{{ __('Note (optional)') }}</label>
                            <input class="form-control" id="r-note" name="note" maxlength="300" value="{{ old('note') }}"></div>
                        <button class="btn btn-danger">{{ __('Save recall and block batches') }}</button>
                    </form>
                </x-core::card.body>
            </x-core::card>
        </div>
        <div class="col-lg-7">
            <x-core::card>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead><tr><th>{{ __('Product') }}</th><th>{{ __('Batches') }}</th><th>{{ __('Notice') }}</th><th class="text-end">{{ __('Blocked') }}</th></tr></thead>
                        <tbody>
                        @forelse ($recalls as $r)
                            <tr>
                                <td>{{ $r->product?->name }}</td>
                                <td>{{ implode(', ', $r->batch_nos) }}</td>
                                <td><a href="{{ $r->source_url }}" rel="noopener noreferrer" target="_blank">{{ $r->issued_on->format('j M Y') }}</a></td>
                                <td class="text-end">{{ $r->batches_blocked }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">{{ __('No recalls yet. Enter one when NDA publishes a notice.') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </x-core::card>
            <div class="mt-3">{{ $recalls->links() }}</div>
        </div>
    </div>
@endsection
