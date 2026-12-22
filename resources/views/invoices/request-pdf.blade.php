{{-- A confirmed payment's invoice, drawn as a PDF by mPDF (App\Billing\RequestInvoices): table cells for layout and colour, the site's colours and font, the riyal sign in its own font. --}}
@php
    $start = $rtl ? 'right' : 'left';
    $end = $rtl ? 'left' : 'right';
    $primary = $colors['primary'] ?? '#063724';
    $accent = $colors['accent'] ?? '#CDAA71';
    $cream = $colors['cream'] ?? '#FBF5EA';
    $muted = $colors['muted'] ?? '#5B6470';
    $border = $colors['border'] ?? '#E7E1D6';
    $text = $colors['text'] ?? '#111827';
    // A name written in the other script keeps its own direction.
    $dir = fn (?string $value) => preg_match('/\p{Arabic}/u', (string) $value) ? 'rtl' : 'ltr';
    // Amounts: the number, then the riyal sign drawn by its own font; always read left to right.
    $money = fn (?string $amount) => $amount === null ? '' : str_replace(\App\Billing\Money::RIYAL_SIGN, '<span style="font-family: riyal;">'.\App\Billing\Money::RIYAL_SIGN.'</span>', e($amount));
    $badge = ['paid' => ['#E3F1E8', '#14532D'], 'partly_refunded' => ['#FEF3C7', '#92400E'], 'refunded' => ['#FDE2E1', '#9F1C1C']][$status];
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8">
<style>
    body { font-family: plex; font-size: 9.5pt; color: {{ $text }}; line-height: 1.55; }
    td { vertical-align: top; }
    .muted { color: {{ $muted }}; }
    .small { font-size: 8.5pt; }
    .label { font-size: 7.5pt; color: {{ $muted }}; font-weight: bold; letter-spacing: 0.4pt; margin-bottom: 1mm; }
    .card { background-color: {{ $cream }}; padding: 5mm 5.5mm; border-radius: 3mm; }
    .name { font-weight: bold; font-size: 11pt; color: {{ $primary }}; }
    .items th { background-color: {{ $primary }}; color: #FFFFFF; font-weight: bold; font-size: 8.5pt; padding: 3mm 4mm; }
    .items td { padding: 4mm; border-bottom: 0.3mm solid {{ $border }}; }
    .totals td { padding: 2.2mm 4mm; }
</style>
</head>
<body>
{{-- The brand band. --}}
<div style="background-color: {{ $primary }}; height: 10mm;"></div>
<div style="background-color: {{ $accent }}; height: 1.6mm;"></div>

<div style="padding: 10mm 15mm 0 15mm;">
    {{-- Who issues it, and which invoice. --}}
    <table width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td width="50%" style="vertical-align: middle; text-align: {{ $start }};">
                @if ($logo)
                    <img src="{{ $logo }}" style="height: 16mm;" alt="{{ $brand }}">
                @else
                    <span style="font-size: 22pt; font-weight: bold; color: {{ $primary }};">{{ $brand }}</span>
                @endif
            </td>
            <td width="50%" style="vertical-align: middle; text-align: {{ $end }};">
                <div style="font-size: 26pt; font-weight: bold; color: {{ $primary }}; line-height: 1.1;">{{ __('invoices.title') }}</div>
                <div style="font-size: 11pt; color: {{ $muted }};" dir="ltr">{{ $request->invoice_number }}</div>
                <table cellpadding="0" cellspacing="0" style="margin-top: 2mm;" align="{{ $end }}">
                    <tr><td style="background-color: {{ $badge[0] }}; color: {{ $badge[1] }}; font-weight: bold; font-size: 9pt; padding: 1.4mm 4.5mm;">{{ __('invoices.status.'.$status) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- From, billed to, and the invoice's details. --}}
    <table width="100%" cellpadding="0" cellspacing="0" style="margin-top: 10mm;">
        <tr>
            <td width="32%" class="card">
                <div class="label">{{ __('invoices.from') }}</div>
                <div class="name">{{ $brand }}</div>
                @if ($fal)<div class="small muted">{{ __('invoices.fal', ['number' => $fal]) }}</div>@endif
                @foreach ($legal as $line)<div class="small muted">{{ $line }}</div>@endforeach
                @if ($address)<div class="small muted">{{ $address }}</div>@endif
                @if ($phone)<div class="small muted" dir="ltr">{{ $phone }}</div>@endif
                @if ($email)<div class="small muted" dir="ltr">{{ $email }}</div>@endif
            </td>
            <td width="2%"></td>
            <td width="30%" class="card">
                <div class="label">{{ __('invoices.billed_to') }}</div>
                <div class="name" dir="{{ $dir($request->name) }}">{{ $request->name ?: '—' }}</div>
                @if ($request->phone)<div class="small muted" dir="ltr">{{ $request->phone }}</div>@endif
                @if ($request->email)<div class="small muted" dir="ltr">{{ $request->email }}</div>@endif
            </td>
            <td width="2%"></td>
            <td width="34%" class="card">
                <div class="label">{{ __('invoices.details') }}</div>
                <table width="100%" cellpadding="0" cellspacing="0" class="small">
                    @foreach (array_filter([
                        'issued' => $issued,
                        'request' => $request->reference(),
                        'paid_on' => $paidOn,
                        'method' => __('invoices.transfer'),
                        'account' => $account,
                        'reference' => $reference,
                    ]) as $key => $value)
                        <tr>
                            <td class="muted" style="padding-top: 0.6mm;">{{ __('invoices.fields.'.$key) }}</td>
                            <td style="text-align: {{ $end }}; padding-top: 0.6mm;" dir="{{ in_array($key, ['request', 'reference'], true) ? 'ltr' : ($rtl ? 'rtl' : 'ltr') }}">{{ $value }}</td>
                        </tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>

    {{-- What was paid for. --}}
    <table width="100%" cellpadding="0" cellspacing="0" class="items" style="margin-top: 9mm; border-collapse: collapse;">
        <thead>
            <tr>
                <th width="7%" style="text-align: {{ $start }};">#</th>
                <th style="text-align: {{ $start }};">{{ __('invoices.item') }}</th>
                <th width="26%" style="text-align: {{ $end }};">{{ __('invoices.amount') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="muted">1</td>
                <td>
                    <div style="font-weight: bold;">{{ $service }} · {{ $mode }}</div>
                    @if ($property)<div class="small muted">{{ $property }}</div>@endif
                    @if ($summary)<div class="small muted">{{ $summary }}</div>@endif
                    @if ($total)<div class="small muted">{{ __('invoices.of_total') }} <span dir="ltr">{!! $money($total) !!}</span></div>@endif
                </td>
                <td style="text-align: {{ $end }}; font-weight: bold;" dir="ltr">{!! $money($amount) !!}</td>
            </tr>
        </tbody>
    </table>

    {{-- Notes beside the totals. --}}
    <table width="100%" cellpadding="0" cellspacing="0" style="margin-top: 6mm;">
        <tr>
            <td width="52%">
                <table width="100%" cellpadding="0" cellspacing="0">
                    @foreach (array_filter([__('invoices.no_vat'), __('invoices.final'), $remaining ? __('invoices.remaining_note') : null]) as $note)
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
                    @if ($total)
                        <tr><td class="muted">{{ __('invoices.service_price') }}</td><td style="text-align: {{ $end }};" dir="ltr">{!! $money($total) !!}</td></tr>
                        <tr><td class="muted">{{ __('invoices.remaining') }}</td><td style="text-align: {{ $end }};" dir="ltr">{!! $money($remaining) !!}</td></tr>
                    @endif
                    <tr><td class="muted" style="border-bottom: 0.3mm solid {{ $border }};">{{ __('invoices.vat') }}</td><td style="text-align: {{ $end }}; border-bottom: 0.3mm solid {{ $border }};">—</td></tr>
                    <tr>
                        <td style="background-color: {{ $primary }}; color: #FFFFFF; font-weight: bold; font-size: 12pt; padding: 3.5mm 4mm;">{{ __('invoices.paid_total') }}</td>
                        <td style="background-color: {{ $primary }}; color: {{ $accent }}; font-weight: bold; font-size: 13pt; padding: 3.5mm 4mm; text-align: {{ $end }};" dir="ltr">{!! $money($amount) !!}</td>
                    </tr>
                    @if ($refunded)
                        <tr><td style="color: #9F1C1C;">{{ __('invoices.refunded', ['date' => $refundedOn]) }}</td><td style="text-align: {{ $end }}; color: #9F1C1C;" dir="ltr">− {!! $money($refunded) !!}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    <div style="margin-top: 14mm; font-size: 11pt; font-weight: bold; color: {{ $primary }};">{{ __('invoices.thanks') }}</div>
    <div class="small muted">{{ __('invoices.electronic') }}</div>
</div>

{{-- Along the foot of the page. --}}
<div style="position: fixed; bottom: 0; left: 0; right: 0;">
    <div style="background-color: {{ $accent }}; height: 1.6mm;"></div>
    <table width="100%" cellpadding="0" cellspacing="0" style="border-collapse: collapse;">
        <tr>
            <td style="background-color: {{ $primary }}; color: #E8EFE9; font-size: 7.5pt; padding: 4mm 15mm; text-align: {{ $start }};"><span style="color: {{ $accent }}; font-weight: bold; font-size: 9pt;">{{ $brand }}</span> · {{ __('invoices.footer') }}</td>
            <td style="background-color: {{ $primary }}; color: #E8EFE9; font-size: 7.5pt; padding: 4mm 15mm; text-align: {{ $end }};" dir="ltr">{{ $site }} · {{ $request->invoice_number }}</td>
        </tr>
    </table>
</div>
</body>
</html>
