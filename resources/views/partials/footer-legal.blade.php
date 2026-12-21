@php
    $footerService ??= app(\App\Branding\Footer::class);
    $footer ??= $footerService->all();
@endphp
{{-- Rights, registration numbers, payments, contact, verification and payment logos: on every kind of page. --}}
<div class="footer-lower border-t border-gray-200">
    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        {{-- The rights on one side, the policies on the other (public footer only). --}}
        <div class="flex flex-col items-center gap-4 sm:flex-row sm:justify-between">
            <div class="space-y-1 text-center text-xs leading-relaxed text-gray-600 sm:text-start" data-test="footer-rights">
                <p>{{ __('ui.footer.rights', ['year' => now()->year]) }}</p>
                <p>{{ __('ui.footer.disclaimer') }}</p>
            </div>
            @if (! empty($legalLinks) || ($legalPages ?? collect())->isNotEmpty())
                <ul class="flex flex-wrap justify-center gap-x-6 gap-y-2 text-xs" data-test="footer-legal-links">
                    @foreach ($legalLinks ?? [] as [$route, $label])
                        <li><a href="{{ route($route) }}" class="footer-link" @if (request()->routeIs($route)) aria-current="page" @endif>{{ \App\Support\TitleCase::english(__($label)) }}</a></li>
                    @endforeach
                    @foreach ($legalPages ?? [] as $footerPage)
                        <li><a href="{{ $footerPage->url() }}" class="footer-link" data-test="footer-page">{{ \App\Support\TitleCase::english($footerPage->localized('title')) }}</a></li>
                    @endforeach
                </ul>
            @endif
        </div>
        <div class="mt-6 flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
            <div class="me-auto max-w-3xl space-y-1 text-start text-[11px] leading-snug text-gray-500">
                @if ($legal = $footerService->localized($footer['legal_text']))
                    @php
                        $legalParts = preg_split('/(0000333930|FL-561622176)/u', $legal, -1, PREG_SPLIT_DELIM_CAPTURE);
                    @endphp
                    <p>
                        @foreach ($legalParts as $part)
                            @if ($footer['legal_url'] && in_array($part, ['0000333930', 'FL-561622176'], true))
                                <a href="{{ $footer['legal_url'] }}" class="underline" target="_blank" rel="noopener noreferrer">{{ $part }}</a>
                            @else
                                <span class="whitespace-pre-line">{{ $part }}</span>
                            @endif
                        @endforeach
                        @if ($footer['legal_url'] && count($legalParts) === 1)
                            <a href="{{ $footer['legal_url'] }}" class="underline" target="_blank" rel="noopener noreferrer">{{ __('ui.footer.more') }}</a>
                        @endif
                    </p>
                @endif
                {{-- The online payment provider in use (Admin > Integrations), unless switched off under Branding, Footer. --}}
                @php($paymentProvider = app(\App\Billing\Payments\Checkout::class)->provider())
                @if ($footer['show_payment_provider'] ?? true)
                <p class="font-semibold" data-test="footer-payment-provider">{{ __('ui.footer.payment_provider_before') }} <a href="{{ $paymentProvider === 'paymob' ? 'https://paymob.com/' : 'https://tuwaiqpay.com.sa/' }}" class="underline" target="_blank" rel="noopener noreferrer">{{ __('billing.providers.'.$paymentProvider) }}</a>{{ __('ui.footer.payment_provider_after') }}</p>
                @endif
                @if ($contact = $footerService->localized($footer['contact_text']))<p class="whitespace-pre-line">{{ $contact }}</p>@endif
            </div>
            <div class="ms-auto flex max-w-full flex-col items-center gap-3">
                @foreach (['verification', 'payment'] as $kind)
                    @php($visibleAssets = collect($footer['assets'])->filter(fn ($asset) => $asset['enabled'] && $asset['kind'] === $kind))
                    @if ($visibleAssets->isNotEmpty())
                        <div class="flex max-w-full flex-wrap items-center justify-center gap-2 rounded-full border border-gray-200 bg-white px-3 py-2" data-test="footer-{{ $kind }}-logos">
                        @foreach ($visibleAssets as $asset)
                            <div class="footer-asset">
                                @if ($kind === 'verification' && $asset['url'])<a href="{{ $asset['url'] }}" target="_blank" rel="noopener noreferrer">@endif
                                <img src="{{ $footerService->assetUrl($asset['file']) }}" alt="{{ $asset['label'] }}" width="120" height="48" loading="lazy" decoding="async" class="h-5 w-10 object-contain">
                                @if ($kind === 'verification' && $asset['url'])</a>@endif
                            </div>
                        @endforeach
                        </div>
                    @endif
                @endforeach
                @if ($footerService->sealShownOn($sealRoute = request()->route()?->getName(), auth()->check()))
                    @php($sealOnPhone = $footerService->sealOnPhone($sealRoute, true))
                    <div class="sbc-verify-seal" data-token="{{ $footer['seal_token'] }}" data-position="bottom-{{ ($localeDirection ?? 'ltr') === 'rtl' ? 'left' : 'right' }}" data-phone="{{ $sealOnPhone }}" @if ($sealOnPhone === 'off') data-seal-hide-mobile @endif @if (! $footer['seal_desktop']) data-seal-hide-desktop @endif data-test="footer-sbc-seal"></div>
                    {{-- Without a position the official script puts the badge here, in the footer, instead of floating it. --}}
                    @if ($sealOnPhone === 'footer')<script>if (matchMedia('(max-width: 639px)').matches) { document.currentScript.previousElementSibling.removeAttribute('data-position'); }</script>@endif
                    <script src="https://eauthenticate.saudibusiness.gov.sa/EAuthSealApi/seal.js" async></script>
                @endif
            </div>
        </div>
        @if ($footer['show_tagline'])<p class="mt-8 text-center text-xs font-medium text-gray-900" data-test="footer-tagline">{{ __('ui.footer.tagline') }}</p>@endif
    </div>
</div>
