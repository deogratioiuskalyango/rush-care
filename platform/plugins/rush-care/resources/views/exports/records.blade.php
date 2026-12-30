<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
    @page { margin: 18mm 12mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #111; }
    h1 { font-size: 14pt; margin: 0 0 2pt; }
    .meta { color: #444; margin: 0 0 10pt; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 0.5pt solid #999; padding: 3pt 4pt; text-align: left; vertical-align: top; }
    th { background: #eef2f7; }
    td.n { text-align: right; }
    .foot { margin-top: 10pt; color: #444; font-size: 8pt; }
</style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <p class="meta">{{ $shop->name }} · {{ \Carbon\Carbon::parse($from)->format('j M Y') }} to {{ \Carbon\Carbon::parse($to)->format('j M Y') }} · printed {{ $printed }}</p>
    <table>
        <thead><tr>@foreach ($head as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse ($rows as $r)
            <tr>@foreach ($r as $v)<td @class(['n' => is_int($v)])>{{ is_int($v) ? number_format($v) : $v }}</td>@endforeach</tr>
        @empty
            <tr><td colspan="{{ count($head) }}">Nothing recorded in these dates.</td></tr>
        @endforelse
        </tbody>
    </table>
    <p class="foot">From Rush Care. Quantities are in the smallest unit sold (tablet, capsule, ml). Amounts in UGX.</p>
</body>
</html>
