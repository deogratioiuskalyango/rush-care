@extends(BaseHelper::getAdminMasterLayoutTemplate())
@php($ugx = fn ($v) => \Botble\RushCare\Domain\Money::format((int) $v))
@php($ago = fn ($t) => $t ? \Carbon\Carbon::parse($t, 'UTC')->diffForHumans() : __('never'))
@php($badge = ['active' => 'success', 'grace' => 'warning', 'read_only' => 'danger', 'none' => 'secondary'])

@section('content')
    @include('plugins/rush-care::admin._flash')
    <p class="text-muted">{{ __('Every shop at a glance. A phone not seen for more than a day, or flagged sales, needs a call.') }}</p>

    <x-core::card class="mb-4">
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead><tr>
                    <th>{{ __('Shop') }}</th><th>{{ __('Phones') }}</th><th>{{ __('Last sync') }}</th>
                    <th class="text-end">{{ __('Sales, 7 days') }}</th><th class="text-end">{{ __('Flagged, 7 days') }}</th>
                    <th>{{ __('Last summary') }}</th><th>{{ __('Subscription') }}</th>
                </tr></thead>
                <tbody>
                @forelse ($rows as $r)
                    @php($stale = $r['devices'] > 0 && (! $r['last_seen'] || \Carbon\Carbon::parse($r['last_seen'], 'UTC')->lt(now()->subDay())))
                    <tr>
                        <td><strong>{{ $r['shop']->name }}</strong><div class="text-muted small">{{ $r['shop']->district }} · {{ $r['shop']->outlet_type === 'drug_shop' ? __('Drug shop') : __('Pharmacy') }}@unless ($r['setup_done']) · {{ __('setting up') }}@endunless</div></td>
                        <td>{{ $r['devices'] }}</td>
                        <td @class(['text-danger fw-bold' => $stale])>{{ $r['devices'] ? $ago($r['last_seen']) : '—' }}</td>
                        <td class="text-end">{{ number_format($r['sales_7d']) }}</td>
                        <td class="text-end @if ($r['flagged_7d']) text-warning fw-bold @endif">{{ number_format($r['flagged_7d']) }}</td>
                        <td>{{ $ago($r['summary_sent']) }}</td>
                        <td><span class="badge bg-{{ $badge[$r['billing']] }}-lt">{{ ['active' => __('Paid'), 'grace' => __('Overdue'), 'read_only' => __('Read-only'), 'none' => __('No plan')][$r['billing']] }}</span>
                            @if ($r['paid_until'])<div class="text-muted small">{{ __('to :date', ['date' => \Carbon\Carbon::parse($r['paid_until'])->format('j M Y')]) }}</div>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted">{{ __('No shops yet. Owners sign up at /counter/signup.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-core::card>

    <div class="row"><div class="col-lg-6">
    <x-core::card><x-core::card.header><x-core::card.title>{{ __('Record a payment received') }}</x-core::card.title></x-core::card.header>
        <x-core::card.body>
            <p class="text-muted">{{ __('For money Rush Care received outside the app: the setup fee, a bank transfer, Mobile Money to the company line. Monthly payments extend the shop\'s paid-until date.') }}</p>
            <form method="POST" action="{{ route('rush-care.shops.payment') }}">
                @csrf
                <div class="mb-3"><label class="form-label" for="p-shop">{{ __('Shop') }}</label>
                    <select class="form-select" id="p-shop" name="shop_id" required><option value="">{{ __('Choose…') }}</option>
                        @foreach ($rows as $r)<option value="{{ $r['shop']->id }}" @selected(old('shop_id') === $r['shop']->id)>{{ $r['shop']->name }}</option>@endforeach</select></div>
                <div class="row">
                    <div class="col-6 mb-3"><label class="form-label" for="p-kind">{{ __('For') }}</label>
                        <select class="form-select" id="p-kind" name="kind"><option value="monthly">{{ __('Months of service') }}</option><option value="setup" @selected(old('kind') === 'setup')>{{ __('Setup fee') }}</option></select></div>
                    <div class="col-6 mb-3"><label class="form-label" for="p-months">{{ __('Months') }}</label>
                        <input class="form-control" id="p-months" name="months" type="number" min="1" max="24" value="{{ old('months', 1) }}"></div>
                </div>
                <div class="mb-3"><label class="form-label" for="p-amount">{{ __('Amount received (UGX)') }}</label>
                    <input class="form-control" id="p-amount" name="amount_ugx" type="number" min="1" step="1" required value="{{ old('amount_ugx', $prices['monthly_ugx']) }}" aria-describedby="p-amount-hint">
                    <div class="form-hint" id="p-amount-hint">{{ __('List price: :m a month, :s setup.', ['m' => $ugx($prices['monthly_ugx']), 's' => $ugx($prices['setup_ugx'])]) }}</div></div>
                <div class="mb-3"><label class="form-label" for="p-note">{{ __('Reference') }}</label>
                    <input class="form-control" id="p-note" name="note" required maxlength="200" placeholder="{{ __('e.g. MoMo transaction ID') }}" value="{{ old('note') }}"></div>
                <button class="btn btn-primary" type="submit">{{ __('Record payment') }}</button>
            </form>
        </x-core::card.body>
    </x-core::card>
    </div></div>
@endsection
