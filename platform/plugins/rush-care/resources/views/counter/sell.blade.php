@extends('plugins/rush-care::counter.layout')
@php($t = fn ($k, $r = []) => trans('plugins/rush-care::counter.'.$k, $r))
@section('title', $t('nav.sell'))
@section('top-right')
    <button type="button" id="rc-sync" class="rc-pill rc-pill--warn">{{ $t('sync.never') }}</button>
@endsection
@section('content')
@include('plugins/rush-care::counter._sell')
@endsection
@push('scripts')
<script>
window.RC = @json($boot);
</script>
<script type="module" src="{{ route('rush-care.counter.asset', 'app.js') }}"></script>
@endpush
