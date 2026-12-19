@php
    $rtl = $locale === 'ar';
    $start = $rtl ? 'right' : 'left';
    $end = $rtl ? 'left' : 'right';
    $money = fn (int $value): string => number_format($value).' '.__('invoice.egp', [], $locale);
    $t = fn (string $key): string => __('invoice.'.$key, [], $locale);
    $pick = fn (array $names): string => ($names[$locale] ?? null) ?: ($names['ar'] ?? '');
@endphp
<style>
    body { font-family: dejavusans; font-size: 11pt; color: #222; }
    h1 { font-size: 22pt; margin: 0; color: #143ca0; }
    .brand { font-size: 16pt; font-weight: bold; text-align: {{ $end }}; }
    table { width: 100%; border-collapse: collapse; margin-top: 10pt; }
    .info th { text-align: {{ $start }}; width: 35%; color: #555; font-weight: normal; padding: 3pt; }
    .info td { padding: 3pt; text-align: {{ $start }}; }
    .lines th { background: #143ca0; color: #fff; padding: 6pt; text-align: {{ $start }}; }
    .lines td { border-bottom: 1px solid #ddd; padding: 6pt; }
    .lines th.num, .lines td.num { text-align: {{ $end }}; }
    .total td { font-weight: bold; font-size: 13pt; border-top: 2px solid #143ca0; }
</style>
<body dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<table><tr><td><h1>{{ $t('title') }}</h1></td><td class="brand">4Deal</td></tr></table>
<table class="info">
    <tr><th>{{ $t('number') }}</th><td dir="ltr">{{ $invoice->number }}</td></tr>
    <tr><th>{{ $t('date') }}</th><td dir="ltr">{{ $date }}</td></tr>
</table>
<h3>{{ $t('customer') }}</h3>
<table class="info">
    <tr><th>{{ $t('name') }}</th><td>{{ $invoice->user_name }}</td></tr>
    @if ($invoice->user_email)
        <tr><th>{{ $t('email') }}</th><td dir="ltr">{{ $invoice->user_email }}</td></tr>
    @endif
    @if ($invoice->user_mobile)
        <tr><th>{{ $t('mobile') }}</th><td dir="ltr">{{ $invoice->user_mobile }}</td></tr>
    @endif
    @if ($invoice->method_name)
        <tr><th>{{ $t('method') }}</th><td>{{ $pick($invoice->method_name) }}</td></tr>
    @endif
</table>
<table class="lines">
    <tr><th>{{ $t('item') }}</th><th class="num">{{ $t('amount') }}</th></tr>
    <tr>
        <td>{{ $t('package') }}: {{ $pick($invoice->package_name) }}<br><small>{{ $t('ads') }}: {{ $invoice->ads_count }} · {{ $t('period') }}: {{ $invoice->period_days }} {{ $t('days') }}</small></td>
        <td class="num">{{ $money($invoice->price) }}</td>
    </tr>
    <tr><td>{{ $t('discount') }}@if ($invoice->coupon_code) ({{ $t('coupon') }}: <span dir="ltr">{{ $invoice->coupon_code }}</span>)@endif</td><td class="num">{{ $money($invoice->discount) }}</td></tr>
    <tr class="total"><td>{{ $t('total') }}</td><td class="num">{{ $money($invoice->total) }}</td></tr>
</table>
</body>
