@extends('plugins/rush-care::counter.layout')
@php($t = fn ($k, $r = []) => trans('plugins/rush-care::counter.records.'.$k, $r))
@section('title', $t('title'))
@section('content')
<main class="rc-main rc-narrow">
    <p class="rc-hint">{{ $t('intro') }}</p>
    <form method="get" action="{{ route('rush-care.counter.records.download') }}" class="rc-panel">
        <fieldset class="rc-fieldset">
            <legend>{{ $t('which') }}</legend>
            @foreach ($types as $type)
                <label class="rc-choice"><input type="radio" name="type" value="{{ $type }}" @checked(old('type', 'sales') === $type) required>
                    <span>{{ $t('types.'.$type) }}<small>{{ $t('hints.'.$type) }}</small></span></label>
            @endforeach
        </fieldset>
        <div class="rc-row2">
            <label class="rc-field"><span>{{ $t('from') }}</span><input type="date" name="from" class="rc-input" required value="{{ old('from', $from) }}" max="{{ $to }}"></label>
            <label class="rc-field"><span>{{ $t('to') }}</span><input type="date" name="to" class="rc-input" required value="{{ old('to', $to) }}" max="{{ $to }}" @error('to') aria-invalid="true" aria-describedby="to-error" @enderror>
                @error('to')<div class="rc-error" id="to-error">{{ $message }}</div>@enderror</label>
        </div>
        <div class="rc-stack">
            <button class="rc-btn" type="submit" name="format" value="pdf">{{ $t('pdf') }}</button>
            <button class="rc-btn rc-btn--secondary" type="submit" name="format" value="csv">{{ $t('csv') }}</button>
        </div>
        <p class="rc-hint">{{ $t('logged') }}</p>
    </form>
</main>
@endsection
