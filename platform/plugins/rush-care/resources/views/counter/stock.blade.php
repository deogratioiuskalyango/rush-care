@extends('plugins/rush-care::counter.layout')
@php($t = fn ($k, $r = []) => trans('plugins/rush-care::counter.'.$k, $r))
@section('title', $t('stock.title'))
@section('content')
<main class="rc-main rc-medium">
    @if (session('status'))<div class="rc-alert rc-alert--ok" role="status">{{ session('status') }}</div>@endif
    @if ($canManageStock && $rows->isNotEmpty())
        <div class="rc-page-head"><span></span><a class="rc-btn rc-btn--inline rc-btn--sm" href="{{ route('rush-care.counter.stock-in') }}">{{ $t('stock.add') }}</a></div>
    @endif
    @if ($rows->isEmpty())
        <div class="rc-panel rc-empty">
            <p>{{ $t('stock.empty') }}</p>
            @if ($canManageStock)<a class="rc-btn rc-btn--inline" href="{{ route('rush-care.counter.stock-in') }}">{{ $t('stock.add') }}</a>@endif
        </div>
    @else
        @if ($canManageStock)
            <div class="rc-summary">
                <span class="rc-muted">{{ $t('stock.total_value') }}</span>
                <strong class="rc-num">{{ \Botble\RushCare\Domain\Money::format($totalValue) }}</strong>
            </div>
        @endif
        <ul class="rc-list">
            @foreach ($rows as $row)
                <li class="rc-item">
                    <div class="rc-item__head">
                        <div class="rc-item__name">{{ $row['name'] }}</div>
                        <div class="rc-item__qty rc-num" aria-label="{{ $t('stock.on_hand') }}">{{ number_format($row['on_hand']) }}</div>
                    </div>
                    <div class="rc-item__meta">
                        @if ($row['detail'])<span>{{ $row['detail'] }}</span>@endif
                        @if ($row['class_block'])
                            @include('plugins/rush-care::counter._badge', ['tone' => 'danger', 'text' => $t('badges.'.$row['class_block'], ['class' => $row['class']])])
                        @elseif ($row['on_hand'] <= 0)
                            @include('plugins/rush-care::counter._badge', ['tone' => 'danger', 'text' => $t('badges.out')])
                        @elseif ($row['low'])
                            @include('plugins/rush-care::counter._badge', ['tone' => 'warn', 'text' => $t('badges.low', ['qty' => $row['sellable']])])
                        @endif
                        @if ($row['antimicrobial'])
                            @include('plugins/rush-care::counter._badge', ['tone' => 'info', 'text' => $t('badges.antibiotic')])
                        @endif
                        @if ($canManageStock && $row['value'] > 0)<span class="rc-num">{{ $t('stock.value') }}: {{ \Botble\RushCare\Domain\Money::format($row['value']) }}</span>@endif
                    </div>
                    @if ($row['batches']->isNotEmpty())
                        <ul class="rc-batches">
                            @foreach ($row['batches'] as $b)
                                <li>
                                    <span>{{ $t('stock.batch') }} {{ $b['batch_no'] }}</span>
                                    <span class="rc-muted">{{ $b['expiry']->format('j M Y') }}</span>
                                    @if (in_array($b['reason'], ['expired', 'recalled', 'blocked'], true))
                                        @include('plugins/rush-care::counter._badge', ['tone' => 'danger', 'text' => $t('badges.'.$b['reason'])])
                                    @elseif (is_int($b['bucket']))
                                        @include('plugins/rush-care::counter._badge', ['tone' => 'warn', 'text' => $t('badges.expires_in', ['days' => $b['days']])])
                                    @endif
                                    <span class="rc-batch__qty rc-num">{{ number_format($b['on_hand']) }} {{ $row['unit'] }}{{ abs($b['on_hand']) === 1 ? '' : 's' }}</span>
                                    @can('rc.adjust-stock')<a class="rc-batch__act" href="{{ route('rush-care.counter.adjust', $b['id']) }}" aria-label="{{ $t('stock.adjust_for', ['batch' => $b['batch_no']]) }}">{{ $t('stock.adjust') }}</a>@endcan
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</main>
@endsection
