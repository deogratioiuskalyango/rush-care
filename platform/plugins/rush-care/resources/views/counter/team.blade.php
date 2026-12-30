@extends('plugins/rush-care::counter.layout')
@php($t = fn ($k, $r = []) => trans('plugins/rush-care::counter.team.'.$k, $r))
@php($roles = ['attendant' => trans('plugins/rush-care::counter.roles.attendant'), 'pharmacist' => trans('plugins/rush-care::counter.roles.pharmacist'), 'owner' => trans('plugins/rush-care::counter.roles.owner')])
@section('title', $t('title'))
@section('content')
<main class="rc-main rc-medium">
    @if (session('status'))<div class="rc-alert rc-alert--ok" role="status">{{ session('status') }}</div>@endif

    @if (session('rc_pair_code'))
        <div class="rc-panel" role="status" style="border-color: var(--rc-brand); background: var(--rc-brand-tint); margin-bottom: var(--rc-space-5)">
            <p style="margin-top: 0"><strong>{{ $t('code_for', ['label' => session('rc_pair_label')]) }}</strong></p>
            <p class="rc-big rc-num" style="letter-spacing: .2em; margin: var(--rc-space-2) 0">{{ chunk_split(session('rc_pair_code'), 3, ' ') }}</p>
            <p class="rc-muted" style="margin-bottom: 0">{{ $t('code_steps', ['url' => $pairUrl, 'min' => \Botble\RushCare\Services\DeviceService::CODE_MINUTES]) }}</p>
        </div>
    @endif

    <h2 style="margin-top: 0">{{ $t('staff') }}</h2>
    @if ($staff->isEmpty())
        <div class="rc-panel rc-empty"><p>{{ $t('staff_empty') }}</p></div>
    @else
        <ul class="rc-list">
            @foreach ($staff as $s)
                <li class="rc-item">
                    <details @if ($errors->has('pin_'.$s->id)) open @endif>
                        <summary class="rc-item__head" style="cursor: pointer; min-height: var(--rc-tap); align-items: center">
                            <span class="rc-item__name">{{ $s->name }}</span>
                            <span class="rc-muted">{{ $roles[$s->role] ?? $s->role }}</span>
                            @unless ($s->active)@include('plugins/rush-care::counter._badge', ['tone' => 'warn', 'text' => $t('off')])@endunless
                        </summary>
                        <form method="post" action="{{ route('rush-care.counter.team.staff.update', $s->id) }}" style="margin-top: var(--rc-space-3)">
                            @csrf
                            <div class="rc-grid-2">
                                <label class="rc-field"><span>{{ $t('role') }}</span><select name="role" class="rc-input">@foreach ($roles as $v => $l)<option value="{{ $v }}" @selected($s->role === $v)>{{ $l }}</option>@endforeach</select></label>
                                <label class="rc-field"><span>{{ $t('limit') }}</span><input name="discount_limit_ugx" type="number" inputmode="numeric" min="0" step="1" class="rc-input rc-num" value="{{ $s->discount_limit_ugx }}"></label>
                            </div>
                            <label class="rc-field"><span>{{ $t('new_pin') }}</span>
                                <input name="pin" type="password" inputmode="numeric" autocomplete="new-password" maxlength="6" class="rc-input rc-num" @error('pin_'.$s->id) aria-invalid="true" aria-describedby="pin-{{ $s->id }}-error" @enderror>
                                @error('pin_'.$s->id)<div class="rc-error" id="pin-{{ $s->id }}-error">{{ $message }}</div>@enderror</label>
                            <input type="hidden" name="active" value="0">
                            <label class="rc-choice"><input type="checkbox" name="active" value="1" @checked($s->active)><span>{{ $t('active') }}</span></label>
                            <button class="rc-btn rc-btn--secondary" type="submit">{{ $t('save') }}</button>
                        </form>
                    </details>
                </li>
            @endforeach
        </ul>
    @endif

    <form method="post" action="{{ route('rush-care.counter.team.staff') }}" class="rc-panel" style="margin-top: var(--rc-space-4)">
        @csrf
        <h3 style="margin-top: 0">{{ $t('add_staff') }}</h3>
        <label class="rc-field"><span>{{ $t('name') }}</span><input name="name" class="rc-input" required maxlength="80" value="{{ old('name') }}" autocomplete="off"></label>
        <div class="rc-grid-2">
            <label class="rc-field"><span>{{ $t('role') }}</span><select name="role" class="rc-input">@foreach ($roles as $v => $l)<option value="{{ $v }}" @selected(old('role', 'attendant') === $v)>{{ $l }}</option>@endforeach</select></label>
            <label class="rc-field"><span>{{ $t('limit') }}</span><input name="discount_limit_ugx" type="number" inputmode="numeric" min="0" step="1" class="rc-input rc-num" value="{{ old('discount_limit_ugx', 0) }}"></label>
        </div>
        <label class="rc-field"><span>{{ $t('pin') }}</span>
            <input name="pin" type="password" inputmode="numeric" autocomplete="new-password" maxlength="6" required class="rc-input rc-num" aria-describedby="pin-hint @error('pin') pin-error @enderror" @error('pin') aria-invalid="true" @enderror>
            <small id="pin-hint">{{ $t('pin_hint') }}</small>
            @error('pin')<div class="rc-error" id="pin-error">{{ $message }}</div>@enderror</label>
        <button class="rc-btn" type="submit">{{ $t('add_staff') }}</button>
    </form>

    <h2 style="margin-top: var(--rc-space-6)">{{ $t('phones') }}</h2>
    @if ($devices->isEmpty())
        <div class="rc-panel rc-empty"><p>{{ $t('phones_empty') }}</p></div>
    @else
        <ul class="rc-list">
            @foreach ($devices as $d)
                <li class="rc-item">
                    <div class="rc-item__head" style="align-items: center">
                        <span class="rc-item__name">{{ $d->label }}</span>
                        <form method="post" action="{{ route('rush-care.counter.team.devices.revoke', $d->id) }}" onsubmit="return confirm(@js($t('revoke_confirm', ['label' => $d->label])))">@csrf<button class="rc-btn rc-btn--secondary rc-btn--sm rc-btn--inline" type="submit">{{ $t('revoke') }}</button></form>
                    </div>
                    <div class="rc-item__meta">
                        @if ($d->paired_at)<span>{{ $t('last_seen', ['when' => ($d->last_seen_at ?? $d->paired_at)->timezone('Africa/Kampala')->format('j M, H:i')]) }}</span>
                        @elseif ($d->pair_expires_at && $d->pair_expires_at->isFuture())<span>{{ $t('waiting') }}</span>
                        @else<span>{{ $t('expired') }}</span>@endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
    <form method="post" action="{{ route('rush-care.counter.team.devices') }}" class="rc-panel" style="margin-top: var(--rc-space-4)">
        @csrf
        <h3 style="margin-top: 0">{{ $t('pair') }}</h3>
        <label class="rc-field"><span>{{ $t('label') }}</span><input name="label" class="rc-input" required maxlength="60" placeholder="{{ $t('label_example') }}" autocomplete="off">
            @error('label')<div class="rc-error">{{ $message }}</div>@enderror</label>
        <button class="rc-btn rc-btn--secondary" type="submit">{{ $t('make_code') }}</button>
    </form>
</main>
@endsection
