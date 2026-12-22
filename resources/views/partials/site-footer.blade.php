{{-- The public footer, on the brand's dark green: the logo, description and social links (Admin → Branding → Footer), quick links, services, property types and the newsletter, then the legal row. --}}
@php
    $footerService = app(\App\Branding\Footer::class);
    $footer = $footerService->all();
    $storeBadges = [
        // Black, to sit with the App Store and Google Play badges: Google's own badge artwork (its text in white) on a black card.
        'chrome' => ['file' => 'chrome-web-store-badge-black.webp', 'width' => 336, 'height' => 103],
        'apple' => ['file' => 'app-store-badge.svg', 'width' => 120, 'height' => 40],
        'android' => ['file' => 'google-play-badge.webp', 'width' => 336, 'height' => 130],
    ];
    $columns = \Illuminate\Support\Arr::except($footerNav, 'ui.footer.legal');
    // The first offered property types (Admin > Properties > Types, in their order).
    $propertyTypes = array_slice($realEstate->typeCodes(), 0, 6);
    $newsletterShown = app(\App\Support\SitePages::class)->url('newsletter') !== null;
    $footerEmail = (string) app(\App\Settings\SettingsService::class)->get('contact.email');
    $footerPhone = (string) app(\App\Settings\SettingsService::class)->get('contact.phone');
    $footerContact = $footerEmail !== '' || $footerPhone !== '';
@endphp
<footer class="site-footer text-sm" data-test="site-footer">
    <div class="footer-upper mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-8 lg:py-16">
        <div class="grid items-start gap-10 lg:grid-cols-12">
            <div class="space-y-5 lg:col-span-3">
                @if ($footer['show_logo'])<x-brand-mark size="h-10" inverse class="max-w-full text-xl text-white" data-test="footer-logo" />@endif
                @if ($description = $footerService->localized($footer['description']))<p class="max-w-xs whitespace-pre-line leading-relaxed">{{ $description }}</p>@endif
                <x-fal-licence dark />
                @if ($footer['socials'])
                    <ul class="footer-socials" aria-label="{{ __('ui.footer.socials') }}">
                        @foreach ($footer['socials'] as $social)
                            <li><a href="{{ $social['url'] }}" class="footer-social-link" aria-label="{{ $social['label'] }}" target="_blank" rel="noopener noreferrer">
                                @svg(\App\Branding\Footer::iconComponent($social['icon']), 'h-4 w-4', ['aria-hidden' => 'true'])
                            </a></li>
                        @endforeach
                    </ul>
                @endif
                <div class="flex flex-wrap gap-1">
                    @foreach (\App\Branding\Footer::STORES as $key => $icon)
                        @if ($footer['stores'][$key]['enabled'])
                            <a href="{{ $footer['stores'][$key]['url'] }}" class="footer-store-link" data-test="footer-store-{{ $key }}" target="_blank" rel="noopener noreferrer">
                                <img src="{{ asset($storeBadges[$key]['file']) }}" alt="{{ __('ui.footer.get_app').' '.__('ui.footer.stores.'.$key) }}" width="{{ $storeBadges[$key]['width'] }}" height="{{ $storeBadges[$key]['height'] }}" loading="lazy" decoding="async">
                            </a>
                        @endif
                    @endforeach
                </div>
            </div>

            <nav aria-label="{{ __('ui.footer.label') }}" class="grid grid-cols-2 gap-8 sm:grid-cols-3 lg:col-span-6">
                @foreach ($columns as $heading => $links)
                    <div>
                        <h2 class="font-sans font-semibold text-white">{{ \App\Support\TitleCase::english(__($heading)) }}</h2>
                        <ul class="mt-5 space-y-3">
                            @foreach ($links as [$route, $label])
                                <li><a href="{{ route($route) }}" class="footer-link" @if (request()->routeIs($route)) aria-current="page" @endif>{{ \App\Support\TitleCase::english(__($label)) }}</a></li>
                            @endforeach
                            @if ($heading === 'ui.footer.support')
                                @foreach (\App\Models\RequestForm::custom() as $formKey => $customForm)
                                    @if ($customForm['enabled'])
                                        <li><a href="{{ route('forms.show', $formKey) }}" class="footer-link" data-test="footer-form-{{ $formKey }}">{{ \App\Models\RequestForm::nameOf($formKey) }}</a></li>
                                    @endif
                                @endforeach
                            @endif
                            @foreach ($footerPages->get(\Illuminate\Support\Str::afterLast($heading, '.')) ?? [] as $footerPage)
                                <li><a href="{{ $footerPage->url() }}" class="footer-link" data-test="footer-page">{{ \App\Support\TitleCase::english($footerPage->localized('title')) }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
                <div class="col-span-2 text-center sm:col-span-1 sm:text-start" data-test="footer-property-types">
                    <h2 class="font-sans font-semibold text-white">{{ __('ui.footer.types') }}</h2>
                    <ul class="mt-5 space-y-3">
                        @foreach ($propertyTypes as $type)
                            <li><a href="{{ route('properties.index', ['type' => $type]) }}" class="footer-link">{{ $realEstate->typeName($type) }}</a></li>
                        @endforeach
                    </ul>
                </div>
            </nav>

            @if ($newsletterShown || $footerContact)
                <div class="lg:col-span-3" data-test="footer-newsletter">
                    @if ($newsletterShown)
                    <h2 class="font-sans font-semibold text-white">{{ __('ui.footer.newsletter_title') }}</h2>
                    <p class="mt-4 leading-relaxed">{{ __('ui.footer.newsletter_body') }}</p>
                    <form method="POST" action="{{ route('newsletter.subscribe') }}" class="mt-5">
                        @csrf
                        <label for="footer-newsletter-email" class="sr-only">{{ __('ui.footer.newsletter_email') }}</label>
                        <div class="flex items-center gap-2 rounded-full bg-white/10 p-1.5 ps-5 ring-1 ring-white/15 focus-within:ring-white/40">
                            <input id="footer-newsletter-email" name="email" type="email" required maxlength="190" autocomplete="email" dir="ltr"
                                   placeholder="{{ __('ui.footer.newsletter_email') }}" class="min-w-0 flex-1 border-0 !bg-transparent p-0 text-sm text-white placeholder:text-white/50 focus:ring-0">
                            <button type="submit" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-accent text-on-accent transition hover:bg-accent/90">
                                <span class="sr-only">{{ __('ui.footer.newsletter_submit') }}</span>
                                @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])
                            </button>
                        </div>
                        <x-recaptcha form="newsletter" />
                    </form>
                    @endif
                    {{-- How to reach the office, as plain text (Admin → Settings → Contact). --}}
                    @if ($footerContact)
                        <div @class(['mt-8' => $newsletterShown]) data-test="footer-contact">
                            <h2 class="font-sans font-semibold text-white">{{ __('ui.footer.contact_title') }}</h2>
                            <ul class="mt-4 flex flex-wrap items-center justify-center gap-x-6 gap-y-2 lg:block lg:space-y-2">
                                @if ($footerEmail !== '')
                                    <li><a href="mailto:{{ $footerEmail }}" class="footer-link inline-flex items-center gap-2.5">@svg('lucide-mail', 'h-4 w-4 shrink-0 text-accent', ['aria-hidden' => 'true'])<span dir="ltr">{{ $footerEmail }}</span></a></li>
                                @endif
                                @if ($footerPhone !== '')
                                    <li><a href="tel:{{ \App\Support\MobileNumber::normalize($footerPhone) ?? $footerPhone }}" class="footer-link inline-flex items-center gap-2.5">@svg('lucide-phone', 'h-4 w-4 shrink-0 text-accent', ['aria-hidden' => 'true'])<span class="tabular-nums" dir="ltr">{{ \App\Support\MobileNumber::local($footerPhone) }}</span></a></li>
                                @endif
                            </ul>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
    @include('partials.footer-legal', ['legalLinks' => $footerNav['ui.footer.legal'] ?? [], 'legalPages' => $footerPages->get('legal') ?? collect()])
</footer>
