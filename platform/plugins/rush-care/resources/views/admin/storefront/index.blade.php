@extends(BaseHelper::getAdminMasterLayoutTemplate())

@section('content')
    @include('plugins/rush-care::admin._flash')

    @if ($shop === null)
        <x-core::card>
            <x-core::card.body>
                <h2 class="h3">{{ __('Choose the shop that fills website orders') }}</h2>
                <p>{{ __('Website stock comes from one shop\'s shelves. Put that shop\'s id in the server settings as RUSH_CARE_STOREFRONT_SHOP_ID, then come back here to link products.') }}</p>
                @if ($shops->isEmpty())
                    <p class="text-muted mb-0">{{ __('No shops yet. A shop is created when an owner signs up.') }}</p>
                @else
                    <table class="table table-sm mb-0">
                        <thead><tr><th>{{ __('Shop') }}</th><th>{{ __('Id') }}</th></tr></thead>
                        <tbody>@foreach ($shops as $s)<tr><td>{{ $s->name }}</td><td><code class="user-select-all">{{ $s->id }}</code></td></tr>@endforeach</tbody>
                    </table>
                @endif
            </x-core::card.body>
        </x-core::card>
    @else
        <p class="text-muted">{{ __('Website stock comes from :shop. Link a website product to the item on the shop\'s shelves and say how many units one website item holds (a strip of 10 tablets = 10). Web orders then come off the same stock as counter sales, expired and recalled batches are never offered, and the number updates every 10 minutes.', ['shop' => $shop->name]) }}</p>

        <form class="mb-3 d-flex gap-2" method="GET" role="search">
            <label class="visually-hidden" for="ws-q">{{ __('Search website products') }}</label>
            <input class="form-control" id="ws-q" name="q" value="{{ $q }}" placeholder="{{ __('Search website products') }}" style="max-width: 22rem">
            <button class="btn btn-outline-secondary">{{ __('Search') }}</button>
        </form>

        <x-core::card>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead><tr><th>{{ __('Website product') }}</th><th class="text-end">{{ __('On the website') }}</th><th>{{ __('Shop item and units per website item') }}</th></tr></thead>
                    <tbody>
                        @forelse ($products as $p)
                            @php($link = $links->get($p->id))
                            <tr>
                                <td>
                                    {{ $p->name }}
                                    @if ($link === null)<span class="badge bg-warning text-warning-fg ms-1">{{ __('Not linked') }}</span>@endif
                                </td>
                                <td class="text-end text-nowrap" style="font-variant-numeric: tabular-nums">
                                    {{ number_format((int) $p->quantity) }}
                                    @if ($link !== null)
                                        <div class="small text-muted">{{ __(':units units on sellable batches', ['units' => number_format($sellable[$link->shop_product_id] ?? 0)]) }}</div>
                                    @endif
                                </td>
                                <td>
                                    <form class="d-flex flex-wrap gap-2 align-items-center" method="POST" action="{{ route('rush-care.storefront.link', $p->id) }}">
                                        @csrf
                                        <label class="visually-hidden" for="ws-item-{{ $p->id }}">{{ __('Shop item for :name', ['name' => $p->name]) }}</label>
                                        <select class="form-select" id="ws-item-{{ $p->id }}" name="shop_product_id" style="min-width: 14rem; flex: 1">
                                            <option value="">{{ __('Not linked') }}</option>
                                            @foreach ($items as $i)
                                                <option value="{{ $i->id }}" @selected($link?->shop_product_id === $i->id)>{{ $i->displayName() }}</option>
                                            @endforeach
                                        </select>
                                        <label class="visually-hidden" for="ws-units-{{ $p->id }}">{{ __('Units per website item') }}</label>
                                        <input class="form-control" id="ws-units-{{ $p->id }}" name="base_units_per_item" type="number" min="1" max="100000" inputmode="numeric" value="{{ $link?->base_units_per_item ?? 1 }}" style="width: 6rem" title="{{ __('Units per website item') }}">
                                        <button class="btn btn-primary">{{ __('Save') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-muted py-4">{{ $q !== '' ? __('No website products match ":q".', ['q' => $q]) : __('No website products yet. Add them under Ecommerce → Products.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($products->hasPages())<div class="card-footer">{{ $products->links() }}</div>@endif
        </x-core::card>
        @if ($items->isEmpty())
            <p class="text-muted mt-3">{{ __(':shop has no items yet. Add them on the counter under Products, then link them here.', ['shop' => $shop->name]) }}</p>
        @endif
    @endif
@endsection
