@extends('plugins/rush-care::counter.layout')
@php($t = fn ($k, $r = []) => trans('plugins/rush-care::counter.credit.'.$k, $r))
@section('title', $t('title'))
@section('content')
<main class="rc-main rc-medium">
    @if ($rows->isEmpty())
        <div class="rc-panel rc-empty"><p>{{ $t('empty') }}</p></div>
    @else
        <div class="rc-summary"><span class="rc-muted">{{ $t('total_owed') }}</span><strong class="rc-num">{{ \Botble\RushCare\Domain\Money::format($rows->sum('owed')) }}</strong></div>
        <ul class="rc-list">
            @foreach ($rows as $c)
                <li class="rc-item">
                    <a class="rc-item__head" href="{{ route('rush-care.counter.customer', $c->id) }}" style="color: inherit; text-decoration: none; min-height: var(--rc-tap)">
                        <span class="rc-item__name">{{ $c->name }}</span>
                        <span class="rc-item__qty rc-num">{{ \Botble\RushCare\Domain\Money::format($c->owed) }}</span>
                    </a>
                    <div class="rc-item__meta">
                        @if ($c->phone)<span class="rc-num">{{ $c->phone }}</span>@endif
                        @if ($c->owed <= 0)@include('plugins/rush-care::counter._badge', ['tone' => 'ok', 'text' => $t('paid_up')])@endif
                        @unless ($c->consent)<span class="rc-muted">{{ $t('no_sms') }}</span>@endunless
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</main>
@endsection
