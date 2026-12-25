@props(['place', 'amount', 'only' => null])
{{--
    Tabby's and Tamara's own messages for an amount, each once it takes payments here and its public key is
    saved (Admin > Integrations). place: form (beside a request form) or payment (the payment page); only: one
    provider. Drawn by resources/js/instalments.ts.
--}}
@php
    $tabby = app(\App\Billing\Instalments\TabbyClient::class);
    $tamara = app(\App\Billing\Instalments\TamaraClient::class);
    $available = app(\App\Billing\Instalments\InstalmentPayments::class)->providers();
    $currency = (string) config('saas.currency', 'SAR');
    $shared = ['data-place' => $place, 'data-price' => number_format((float) $amount, 2, '.', ''), 'data-lang' => app()->getLocale() === 'ar' ? 'ar' : 'en', 'data-currency' => $currency];
    $messages = array_filter([
        'tabby' => $tabby->publicKey() !== '' ? [
            'data-public-key' => $tabby->publicKey(),
            'data-merchant-code' => $tabby->merchantCode(),
            'data-src' => rtrim((string) config('services.tabby.widget_url'), '/').($place === 'payment' ? '/tabby-card.js' : '/tabby-promo.js'),
        ] : null,
        'tamara' => $tamara->publicKey() !== '' ? [
            'data-public-key' => $tamara->publicKey(),
            'data-country' => ['SAR' => 'SA', 'AED' => 'AE', 'BHD' => 'BH', 'KWD' => 'KW', 'OMR' => 'OM'][$currency] ?? 'SA',
            'data-src' => config('services.tamara.widget_urls.'.$tamara->environment()),
        ] : null,
    ], fn ($data, $provider) => $data !== null && in_array($provider, $available, true) && ($only === null || $only === $provider), ARRAY_FILTER_USE_BOTH);
@endphp
@if ($messages !== [])
    <div {{ $attributes->class('space-y-2') }}>
        @foreach ($messages as $provider => $data)
            <div id="instalments-{{ $provider }}-{{ $place }}" class="min-h-px w-full" data-instalments="{{ $provider }}" @foreach ([...$shared, ...$data] as $name => $value) {{ $name }}="{{ $value }}" @endforeach></div>
        @endforeach
    </div>
@endif
