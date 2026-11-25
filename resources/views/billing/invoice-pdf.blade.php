{{-- A paid payment's invoice, drawn as a PDF by mPDF (App\Billing\Invoices\InvoicePdf): table cells for layout and colour, the site's colours and font. --}}
@php
    $start = $rtl ? 'right' : 'left';
    $end = $rtl ? 'left' : 'right';
    $primary = $colors['primary'] ?? '#4f46e5';
    $accent = $colors['accent'] ?? '#0ea5e9';
    $cream = $colors['cream'] ?? '#f8fafc';
    $muted = $colors['muted'] ?? '#475569';
    $border = $colors['border'] ?? '#e2e8f0';
    $text = $colors['text'] ?? '#0f172a';
    // A name or address written in the other script keeps its own direction.
    $dir = fn (?string $value) => preg_match('/\p{Arabic}/u', (string) $value) ? 'rtl' : 'ltr';
    // Amounts read in the invoice's direction: "49 ر.س" in Arabic, "SAR 49" in English.
    $moneyDir = $rtl ? 'rtl' : 'ltr';
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8">
<style>
    body { font-family: plex; font-size: 9.5pt; color: {{ $text }}; line-height: 1.5; }
    td { vertical-align: top; }
    .muted { color: {{ $muted }}; }
    .small { font-size: 8.5pt; }
    .label { font-size: 7.5pt; color: {{ $muted }}; font-weight: bold; letter-spacing: 0.6pt; }
    .card { background-color: {{ $cream }}; padding: 4.5mm 5mm; }
    .name { font-weight: bold; font-size: 10.5pt; color: {{ $primary }}; }
    .items th { background-color: {{ $primary }}; color: #FFFFFF; font-weight: bold; font-size: 8.5pt; padding: 3mm 4mm; }
    .items td { padding: 3.5mm 4mm; border-bottom: 0.3mm solid {{ $border }}; }
    .totals td { padding: 2mm 4mm; }
</style>
</head>
<body>
{{-- The brand band. --}}
<div style="background-color: {{ $primary }}; height: 9mm;"></div>
<div style="background-color: {{ $accent }}; height: 1.6mm;"></div>

<div style="padding: 9mm 15mm 0 15mm;">
    {{-- Who issues it, and which invoice. --}}
    <table width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td width="50%" style="vertical-align: middle; text-align: {{ $start }};">
                @if ($logo)
                    <img src="{{ $logo }}" style="height: 15mm;" alt="{{ $brand }}">
                @else
                    <span style="font-size: 22pt; font-weight: bold; color: {{ $primary }};">{{ $brand }}</span>
                @endif
            </td>
            <td width="50%" style="vertical-align: middle; text-align: {{ $end }};">
                <div style="font-size: 26pt; font-weight: bold; color: {{ $primary }}; line-height: 1.1;">{{ __('billing.invoice.title') }}</div>
                <div style="font-size: 11pt; color: {{ $muted }};" dir="ltr">{{ $payment->invoice_number }}</div>
                <table cellpadding="0" cellspacing="0" style="margin-top: 2mm;" align="{{ $end }}">
                    <tr>
                        @if ($refunded)
                            <td style="background-color: #FDE2E1; color: #9F1C1C; font-weight: bold; font-size: 9pt; padding: 1.4mm 4.5mm;">{{ __('billing.invoice.refunded', ['date' => $refunded]) }}</td>
                        @else
                            <td style="background-color: {{ $accent }}; color: {{ $primary }}; font-weight: bold; font-size: 9pt; padding: 1.4mm 4.5mm;">{{ __('billing.invoice.paid') }}</td>
                        @endif
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- From, billed to, and the invoice's details. --}}
    <table width="100%" cellpadding="0" cellspacing="0" style="margin-top: 9mm;">
        <tr>
            <td width="32%" class="card">
                <div class="label">{{ __('billing.invoice.from') }}</div>
                <div class="name">{{ $brand }}</div>
                @foreach ([...$legal, ...$contact] as $line)<div class="small muted">{{ $line }}</div>@endforeach
                <div class="small muted" dir="ltr">{{ $site }}</div>
            </td>
            <td width="2%"></td>
            <td width="30%" class="card">
                <div class="label">{{ __('billing.invoice.billed_to') }}</div>
                <div class="name" dir="{{ $dir($payment->customer_name) }}">{{ $payment->customer_name ?: '—' }}</div>
                @if ($payment->customer_email)<div class="small muted" dir="ltr">{{ $payment->customer_email }}</div>@endif
                @if ($payment->customer_mobile)<div class="small muted" dir="ltr">{{ $payment->customer_mobile }}</div>@endif
            </td>
            <td width="2%"></td>
            <td width="34%" class="card">
                <div class="label">{{ __('billing.invoice.details') }}</div>
                <table width="100%" cellpadding="0" cellspacing="0" class="small">
                    @foreach (array_filter([
                        'issued' => $issued ?? '—',
                        'reference' => $payment->reference(),
                        'method' => $method,
                        'transaction' => $payment->transaction_id ? \Illuminate\Support\Str::limit($payment->transaction_id, 20) : null,
                        'currency' => $payment->currency,
                    ]) as $key => $value)
                        <tr>
                            <td class="muted" style="padding-top: 0.6mm;">{{ __('billing.invoice.'.$key) }}</td>
                            <td style="text-align: {{ $end }}; padding-top: 0.6mm;" dir="{{ in_array($key, ['reference', 'transaction', 'currency'], true) ? 'ltr' : ($rtl ? 'rtl' : 'ltr') }}">{{ $value }}</td>
                        </tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>

    {{-- What was bought. --}}
    <table width="100%" cellpadding="0" cellspacing="0" class="items" style="margin-top: 8mm; border-collapse: collapse;">
        <thead>
            <tr>
                <th width="7%" style="text-align: {{ $start }};">#</th>
                <th style="text-align: {{ $start }};">{{ __('billing.invoice.item') }}</th>
                <th width="12%" style="text-align: center;">{{ __('billing.invoice.quantity') }}</th>
                <th width="22%" style="text-align: {{ $end }};">{{ __('billing.invoice.amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($items as $index => $item)
                <tr>
                    <td class="muted">{{ $index + 1 }}</td>
                    <td>
                        <div style="font-weight: bold;">{{ $item['name'] }}</div>
                        @if ($item['detail'])<div class="small muted">{{ $item['detail'] }}</div>@endif
                        @if ($loop->first && $saleNote)<div class="small muted">{{ $saleNote }}</div>@endif
                    </td>
                    <td style="text-align: center;">1</td>
                    <td style="text-align: {{ $end }};" dir="{{ $moneyDir }}">{{ $item['amount'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- Notes beside the totals. --}}
    <table width="100%" cellpadding="0" cellspacing="0" style="margin-top: 5mm;">
        <tr>
            <td width="52%">
                <table width="100%" cellpadding="0" cellspacing="0">
                    @foreach (array_filter([__('billing.invoice.no_vat'), (app(\App\Branding\Footer::class)->all()['show_payment_provider'] ?? true) && in_array($payment->provider, \App\Models\Payment::ONLINE, true) ? __('ui.footer.payment_provider_before').' '.__('billing.providers.'.$payment->provider).__('ui.footer.payment_provider_after') : null]) as $note)
                        <tr>
                            <td width="1.2mm" style="background-color: {{ $accent }};"></td>
                            <td class="small muted" style="padding: 1.2mm 3.5mm;">{{ $note }}</td>
                        </tr>
                        <tr><td colspan="2" style="height: 2mm;"></td></tr>
                    @endforeach
                </table>
            </td>
            <td width="6%"></td>
            <td width="42%">
                <table width="100%" cellpadding="0" cellspacing="0" class="totals">
                    <tr><td class="muted">{{ __('billing.invoice.subtotal') }}</td><td style="text-align: {{ $end }};" dir="{{ $moneyDir }}">{{ $subtotal }}</td></tr>
                    @if ($discount)
                        <tr><td class="muted">{{ $discountLabel }}</td><td style="text-align: {{ $end }};" dir="{{ $moneyDir }}">− {{ $discount }}</td></tr>
                    @endif
                    <tr><td class="muted" style="border-bottom: 0.3mm solid {{ $border }};">{{ __('billing.invoice.vat') }}</td><td style="text-align: {{ $end }}; border-bottom: 0.3mm solid {{ $border }};">—</td></tr>
                    <tr>
                        <td style="background-color: {{ $primary }}; color: #FFFFFF; font-weight: bold; font-size: 12pt; padding: 3.5mm 4mm;">{{ __('billing.invoice.total') }}</td>
                        <td style="background-color: {{ $primary }}; color: {{ $accent }}; font-weight: bold; font-size: 13pt; padding: 3.5mm 4mm; text-align: {{ $end }};" dir="{{ $moneyDir }}">{{ $total }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <div style="margin-top: 14mm; font-size: 11pt; font-weight: bold; color: {{ $primary }};">{{ __('billing.invoice.thanks') }}</div>
    <div class="small muted">{{ __('billing.invoice.electronic') }}</div>
</div>

{{-- Along the foot of the page. --}}
<div style="position: fixed; bottom: 0; left: 0; right: 0;">
    <div style="background-color: {{ $accent }}; height: 1.6mm;"></div>
    <table width="100%" cellpadding="0" cellspacing="0" style="border-collapse: collapse;">
        <tr>
            <td style="background-color: {{ $primary }}; color: #e0e7ff; font-size: 7.5pt; padding: 4mm 15mm; text-align: {{ $start }};"><span style="color: {{ $accent }}; font-weight: bold; font-size: 9pt;">{{ $brand }}</span> · {{ __('billing.invoice.footer') }}</td>
            <td style="background-color: {{ $primary }}; color: #e0e7ff; font-size: 7.5pt; padding: 4mm 15mm; text-align: {{ $end }};" dir="ltr">{{ $site }} · {{ $payment->invoice_number }}</td>
        </tr>
    </table>
</div>
</body>
</html>
