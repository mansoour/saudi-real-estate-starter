{{-- An order's tax invoice (or its packing slip, without prices), to print or save as PDF from the browser. --}}
@php
    $branding = app(\App\Branding\Branding::class);
    $store = app(\App\Store\Store::class);
    $address = (array) $order->shipping_address;
    $rtl = app()->getLocale() === 'ar';
    $tz = config('saas.business_timezone');
    $zatca = app(\App\Store\Invoices\ZatcaQr::class);
    $qr = $slip ? null : $zatca->svg($order);
    $issued = ($order->paid_at ?? $order->created_at)->timezone($tz)->locale(app()->getLocale());
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $slip ? __('store.invoice.slip_title', ['number' => $order->number]) : __('store.invoice.title', ['number' => $order->number]) }}</title>
    <style>
        body { font-family: "IBM Plex Sans Arabic", Inter, system-ui, sans-serif; color: #111827; margin: 0; background: #f3f4f6; }
        .sheet { max-width: 800px; margin: 24px auto; background: #fff; padding: 40px; border-radius: 12px; }
        h1 { font-size: 22px; margin: 0 0 4px; }
        .muted { color: #6b7280; font-size: 13px; }
        .row { display: flex; justify-content: space-between; gap: 24px; flex-wrap: wrap; margin-top: 24px; }
        table { width: 100%; border-collapse: collapse; margin-top: 24px; font-size: 14px; }
        th, td { padding: 8px 6px; border-bottom: 1px solid #e5e7eb; text-align: start; }
        th { font-size: 12px; text-transform: uppercase; color: #6b7280; }
        .num { text-align: end; white-space: nowrap; }
        .totals { margin-inline-start: auto; width: 320px; max-width: 100%; margin-top: 16px; font-size: 14px; }
        .totals div { display: flex; justify-content: space-between; padding: 4px 0; }
        .grand { font-weight: 700; font-size: 16px; border-top: 2px solid #111827; margin-top: 4px; padding-top: 8px !important; }
        .qr { margin-top: 24px; width: 150px; }
        .qr svg { display: block; width: 150px; height: 150px; }
        .actions { text-align: center; margin: 16px; }
        .actions button { padding: 8px 18px; border-radius: 8px; border: 0; background: #111827; color: #fff; font-weight: 600; cursor: pointer; }
        @media print { body { background: #fff; } .sheet { margin: 0; border-radius: 0; padding: 0; } .actions { display: none; } }
    </style>
</head>
<body>
    <div class="actions"><button type="button" onclick="window.print()">{{ __('store.invoice.print') }}</button></div>
    <div class="sheet" data-test="{{ $slip ? 'packing-slip' : 'invoice' }}">
        <div class="row" style="margin-top:0">
            <div>
                <h1>{{ $slip ? __('store.invoice.slip') : ($zatca->applies() ? __('store.invoice.simplified_tax_invoice') : __('store.invoice.tax_invoice')) }}</h1>
                <p class="muted">{{ __('store.invoice.order', ['number' => $order->number]) }} · {{ __('store.invoice.issued', ['date' => $issued->translatedFormat('j F Y, H:i')]) }}</p>
            </div>
            <div style="text-align:end">
                <strong>{{ $zatca->sellerName() }}</strong>
                @if ($store->get('tax_number'))<p class="muted">{{ __('store.invoice.tax_number') }}: <span dir="ltr">{{ $store->get('tax_number') }}</span></p>@endif
                @if (filled($contact = app(\App\Settings\SettingsService::class)->get('contact.address')))<p class="muted">{{ is_array($contact) ? ($contact[app()->getLocale()] ?? reset($contact)) : $contact }}</p>@endif
            </div>
        </div>

        <div class="row">
            <div>
                <p class="muted">{{ __('store.invoice.bill_to') }}</p>
                <p>{{ $order->customer_name }}<br><span dir="ltr">{{ $order->customer_email }}</span>@if ($order->customer_phone)<br><span dir="ltr">{{ $order->customer_phone }}</span>@endif</p>
            </div>
            @if ($order->requires_shipping)
                <div>
                    <p class="muted">{{ __('store.orders.ship_to') }}</p>
                    <p>{{ $address['street'] ?? '' }} {{ $address['building'] ?? '' }}<br>{{ $address['district'] ?? '' }} {{ $address['city'] ?? '' }} {{ $address['postal_code'] ?? '' }}<br>{{ isset($address['country']) ? \App\Support\Countries::name($address['country']) : '' }}</p>
                    @if (filled($address['notes'] ?? null))<p class="muted">{{ $address['notes'] }}</p>@endif
                </div>
            @endif
        </div>

        <table>
            <thead><tr><th>{{ __('store.invoice.item') }}</th><th>{{ __('store.invoice.sku') }}</th><th class="num">{{ __('store.invoice.quantity') }}</th>@unless ($slip)<th class="num">{{ __('store.invoice.price') }}</th><th class="num">{{ __('store.invoice.total') }}</th>@endunless</tr></thead>
            <tbody>
                @foreach ($order->items as $item)
                    <tr>
                        <td>{{ $item->displayName() }}@if ($item->variantLabel())<br><span class="muted">{{ $item->variantLabel() }}</span>@endif</td>
                        <td dir="ltr">{{ $item->sku }}</td>
                        <td class="num">{{ $item->quantity }}</td>
                        @unless ($slip)
                            <td class="num">{{ $order->money($item->unit_price) }}</td>
                            <td class="num">{{ $order->money($item->total) }}</td>
                        @endunless
                    </tr>
                @endforeach
            </tbody>
        </table>

        @unless ($slip)
            <div class="totals">
                <div><span>{{ __('store.totals.subtotal') }}</span><span>{{ $order->money($order->subtotal) }}</span></div>
                @if ((float) $order->discount_amount > 0)<div><span>{{ __('store.totals.discount') }}</span><span>−{{ $order->money($order->discount_amount) }}</span></div>@endif
                @if ($order->requires_shipping)<div><span>{{ __('store.totals.shipping') }}</span><span>{{ $order->money($order->shipping_amount) }}</span></div>@endif
                @if ((float) $order->cod_fee > 0)<div><span>{{ __('store.totals.cod_fee') }}</span><span>{{ $order->money($order->cod_fee) }}</span></div>@endif
                <div><span>{{ $order->prices_include_tax ? __('store.totals.tax_included', ['percent' => (float) $order->tax_percent]) : __('store.totals.tax', ['percent' => (float) $order->tax_percent]) }}</span><span>{{ $order->money($order->tax_amount) }}</span></div>
                <div class="grand"><span>{{ __('store.totals.total') }}</span><span>{{ $order->money($order->total) }}</span></div>
                @if ((float) $order->refunded_amount > 0)<div><span>{{ __('store.totals.refunded') }}</span><span>−{{ $order->money($order->refunded_amount) }}</span></div>@endif
                <div class="muted"><span>{{ __('store.orders.payment') }}</span><span>{{ __('store.payment_methods.'.$order->payment_method) }} · {{ __('store.payment_statuses.'.$order->payment_status) }}</span></div>
            </div>
            @if ($qr)
                <div class="qr" role="img" aria-label="{{ __('store.invoice.qr_label') }}" data-test="zatca-qr">{!! $qr !!}</div>
            @endif
        @else
            @if ($order->customer_note)<p class="muted" style="margin-top:24px">{{ __('store.checkout.fields.note') }}: {{ $order->customer_note }}</p>@endif
        @endunless
    </div>
</body>
</html>
