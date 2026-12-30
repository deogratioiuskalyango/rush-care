@extends('plugins/rush-care::counter.layout')
@php($t = fn ($k, $r = []) => trans('plugins/rush-care::counter.import.'.$k, $r))
@php($ugx = fn (int $v) => \Botble\RushCare\Domain\Money::format($v))
@section('title', $t('title'))
@section('content')
<main class="rc-main rc-medium">
    @error('form')<div class="rc-alert rc-alert--danger" role="alert">{{ $message }}</div>@enderror
    @if ($preview === null)
        <form method="post" action="{{ route('rush-care.counter.import.upload') }}" enctype="multipart/form-data" class="rc-panel">
            @csrf
            <p style="margin-top: 0">{{ $t('intro') }}</p>
            <ol class="rc-muted" style="padding-left: 1.2em">
                <li>{!! $t('step1', ['link' => '<a href="'.route('rush-care.counter.import.template').'">'.e($t('template')).'</a>']) !!}</li>
                <li>{{ $t('step2') }}</li>
                <li>{{ $t('step3') }}</li>
            </ol>
            <label class="rc-field">
                <span>{{ $t('file') }}</span>
                <input type="file" name="file" accept=".csv,.xlsx,text/csv" class="rc-input" required @error('file') aria-invalid="true" aria-describedby="file-error" @enderror>
                @error('file')<div class="rc-error" id="file-error">{{ $message }}</div>@enderror
            </label>
            <button class="rc-btn" type="submit">{{ $t('check') }}</button>
        </form>
    @else
        @php($good = collect($preview)->whereNotNull('data'))
        @php($bad = collect($preview)->whereNull('data'))
        <div class="rc-strip" style="grid-template-columns: 1fr 1fr">
            <div><span>{{ $t('ready') }}</span><strong class="rc-num">{{ $good->count() }}</strong></div>
            <div><span>{{ $t('problems') }}</span><strong class="rc-num @if ($bad->isNotEmpty()) rc-danger-text @endif">{{ $bad->count() }}</strong></div>
        </div>
        @if ($bad->isNotEmpty())
            <h2>{{ $t('problems_title') }}</h2>
            <ul class="rc-list" style="margin-bottom: var(--rc-space-5)">
                @foreach ($bad as $r)
                    <li class="rc-item">
                        <div class="rc-item__head"><span class="rc-item__name">{{ $t('line', ['n' => $r['line']]) }} · {{ $r['name'] !== '' ? $r['name'] : '—' }}</span></div>
                        <ul class="rc-danger-text" style="margin: var(--rc-space-1) 0 0; padding-left: 1.2em; font-size: var(--rc-text-sm)">@foreach ($r['errors'] as $e)<li>{{ $e }}</li>@endforeach</ul>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($good->isNotEmpty())
            <h2>{{ $t('ready_title') }}</h2>
            <ul class="rc-list" style="margin-bottom: var(--rc-space-5)">
                @foreach ($good as $r)
                    <li class="rc-item">
                        <div class="rc-item__head"><span class="rc-item__name">{{ $r['data']['product'] }}</span><span class="rc-item__qty rc-num">{{ $ugx($r['data']['price_ugx']) }}</span></div>
                        <div class="rc-item__meta">
                            @include('plugins/rush-care::counter._badge', ['tone' => $r['action'] === 'add' ? 'ok' : 'info', 'text' => $t('action_'.$r['action'])])
                            @if ($r['data']['batch'])<span class="rc-num">{{ $t('batch', ['qty' => number_format($r['data']['batch']['qty']), 'batch' => $r['data']['batch']['batch_no'], 'date' => \Illuminate\Support\Carbon::parse($r['data']['batch']['expiry_date'])->format('j M Y')]) }}</span>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
        <div class="rc-stack">
            @if ($good->isNotEmpty())
                <form method="post" action="{{ route('rush-care.counter.import.confirm') }}">@csrf<button class="rc-btn" type="submit">{{ trans_choice('plugins/rush-care::counter.import.save', $good->count(), ['n' => $good->count()]) }}</button></form>
            @endif
            <form method="post" action="{{ route('rush-care.counter.import.cancel') }}">@csrf<button class="rc-btn rc-btn--secondary" type="submit">{{ $t('again') }}</button></form>
        </div>
        @if ($bad->isNotEmpty() && $good->isNotEmpty())<p class="rc-hint" style="margin-top: var(--rc-space-3)">{{ $t('skip_note') }}</p>@endif
    @endif
</main>
@endsection
