<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#1B4FD8">
    <title>{{ trans('plugins/rush-care::delivery.my_deliveries') }} · Rush Care</title>
    {{-- One small page for a low-end phone on mobile data: inline styles, no scripts. --}}
    <style>
        :root { --ink:#0F1E3D; --muted:#475569; --line:#CBD5E1; --brand:#1B4FD8; --brand2:#1E3A8A; --tint:#EAF1FE; --bad:#B42318; --badbg:#FDECEA; --warn:#7A4B00; --warnbg:#FFF3D6; }
        * { box-sizing: border-box; }
        body { margin: 0; font: 16px/1.45 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: var(--ink); background: #F4F7FC; }
        header { background: var(--brand2); color: #fff; padding: 14px 16px; position: sticky; top: 0; z-index: 2; }
        header h1 { margin: 0; font-size: 18px; } header p { margin: 2px 0 0; opacity: .85; font-size: 14px; }
        main { padding: 12px 12px 40px; max-width: 560px; margin: 0 auto; }
        .flash { padding: 12px 14px; border-radius: 12px; margin: 0 0 12px; font-weight: 600; }
        .ok { background: var(--tint); color: var(--brand2); } .err { background: var(--badbg); color: var(--bad); }
        h2 { font-size: 15px; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); margin: 20px 4px 8px; }
        .card { background: #fff; border-radius: 16px; padding: 14px; margin-bottom: 12px; box-shadow: 0 1px 2px rgba(15,30,61,.08); }
        .top { display: flex; justify-content: space-between; gap: 8px; align-items: baseline; }
        .code { font-weight: 800; font-size: 17px; }
        .pill { font-size: 13px; font-weight: 700; padding: 3px 10px; border-radius: 999px; background: var(--tint); color: var(--brand2); white-space: nowrap; }
        .pill.out { background: var(--brand); color: #fff; } .pill.wait { background: var(--warnbg); color: var(--warn); }
        .who { margin: 8px 0 4px; font-weight: 600; } .addr { margin: 0 0 10px; color: var(--muted); }
        .cash { margin: 0 0 12px; font-size: 22px; font-weight: 800; font-variant-numeric: tabular-nums; }
        .cash small { display: block; font-size: 13px; font-weight: 600; color: var(--muted); }
        .row { display: flex; gap: 8px; } .row > * { flex: 1; }
        a.btn, button { display: flex; align-items: center; justify-content: center; min-height: 52px; border-radius: 12px; border: 0; font-family: inherit; font-size: 16px; font-weight: 700; line-height: 1.2; text-decoration: none; cursor: pointer; width: 100%; }
        .primary { background: var(--brand); color: #fff; } .ghost { background: #fff; color: var(--brand2); border: 1.5px solid var(--brand); }
        .danger { background: #fff; color: var(--bad); border: 1.5px solid var(--bad); }
        a.btn.ghost, button.ghost { border: 1.5px solid var(--brand); } button.danger { border: 1.5px solid var(--bad); }
        input { width: 100%; min-height: 52px; border: 1.5px solid var(--line); border-radius: 12px; padding: 0 14px; font-family: inherit; font-size: 20px; font-weight: 600; letter-spacing: .3em; text-align: center; }
        input.reason { font-size: 16px; letter-spacing: 0; text-align: left; }
        input:focus, a:focus-visible, button:focus-visible { outline: 3px solid var(--brand2); outline-offset: 2px; }
        label { display: block; font-weight: 600; margin: 10px 0 6px; }
        details { margin-top: 10px; } summary { color: var(--bad); font-weight: 600; padding: 8px 0; cursor: pointer; }
        .empty { text-align: center; color: var(--muted); padding: 28px 12px; }
        .done { color: var(--muted); font-size: 14px; }
    </style>
</head>
<body>
<header>
    <h1>{{ trans('plugins/rush-care::delivery.my_deliveries') }}</h1>
    <p>{{ $rider->name }} · {{ now()->timezone('Africa/Kampala')->format('D j M') }}</p>
</header>
<main>
    @if (session('rc_ok'))<p class="flash ok" role="status">{{ session('rc_ok') }}</p>@endif
    @if (session('rc_err'))<p class="flash err" role="alert">{{ session('rc_err') }}</p>@endif
    @if ($errors->any())<p class="flash err" role="alert">{{ $errors->first() }}</p>@endif

    @forelse ($open as $d)
        <article class="card">
            <div class="top">
                <span class="code">{{ $d->order?->code }}</span>
                <span @class(['pill', 'out' => $d->status === 'out_for_delivery', 'wait' => $d->status === 'pending'])>{{ $d->statusLabel() }}</span>
            </div>
            <p class="who">{{ $d->recipient_name }}</p>
            <p class="addr">{{ $d->address }}@if ($d->mapUrl())<br><a href="{{ $d->mapUrl() }}" target="_blank" rel="noopener">{{ trans('plugins/rush-care::delivery.open_pin') }}</a>@endif</p>
            <p class="cash"><small>{{ trans('plugins/rush-care::delivery.collect_from_customer') }}</small>{{ $d->cod_amount_ugx ? format_price($d->cod_amount_ugx) : trans('plugins/rush-care::delivery.nothing_already_paid') }}</p>

            <div class="row" style="margin-bottom: 10px">
                <a class="btn ghost" href="tel:{{ $d->recipient_phone }}">{{ trans('plugins/rush-care::delivery.call_customer') }}</a>
            </div>

            @if ($d->status === 'pending')
                <p class="done">{{ trans('plugins/rush-care::delivery.wait_the_pharmacy_is_still_preparing_this_order') }}</p>
            @elseif ($d->status === 'packed')
                <form method="POST" action="{{ route('rush-care.rider.start', [$token, $d->id]) }}">@csrf<button class="primary">{{ trans('plugins/rush-care::delivery.i_have_it_start_delivery') }}</button></form>
            @elseif ($d->status === 'out_for_delivery')
                <form method="POST" action="{{ route('rush-care.rider.delivered', [$token, $d->id]) }}">
                    @csrf
                    <label for="code-{{ $d->id }}">{{ trans('plugins/rush-care::delivery.delivery_code_from_the_customer') }}</label>
                    <input id="code-{{ $d->id }}" name="code" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="one-time-code" required>
                    <div style="height: 8px"></div>
                    <button class="primary">{{ trans('plugins/rush-care::delivery.delivered') }}</button>
                </form>
                <details>
                    <summary>{{ trans('plugins/rush-care::delivery.could_not_deliver') }}</summary>
                    <form method="POST" action="{{ route('rush-care.rider.failed', [$token, $d->id]) }}">
                        @csrf
                        <label for="why-{{ $d->id }}">{{ trans('plugins/rush-care::delivery.what_happened') }}</label>
                        <input class="reason" id="why-{{ $d->id }}" name="reason" maxlength="200" required placeholder="{{ trans('plugins/rush-care::delivery.e_g_customer_not_answering') }}">
                        <div style="height: 8px"></div>
                        <button class="danger">{{ trans('plugins/rush-care::delivery.save_not_delivered') }}</button>
                    </form>
                </details>
            @endif
        </article>
    @empty
        <p class="empty">{{ trans('plugins/rush-care::delivery.no_deliveries_for_you_right_now_pull_down_to_ref') }}</p>
    @endforelse

    @if ($done->isNotEmpty())
        <h2>{{ trans('plugins/rush-care::delivery.today') }}</h2>
        @foreach ($done as $d)
            <p class="card done"><strong>{{ $d->order?->code }}</strong> · {{ $d->statusLabel() }} · {{ $d->recipient_name }}</p>
        @endforeach
    @endif
</main>
</body>
</html>
