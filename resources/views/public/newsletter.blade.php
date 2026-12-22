@php($brand = app(\App\Branding\Branding::class)->name())
@php($custom = app(\App\Support\SitePages::class)->custom('newsletter'))
@php(app(\App\Support\PageMeta::class)->describe($custom ? $custom->localized('summary') : __('public.newsletter.intro')))
<x-layouts.public :title="app(\App\Support\SitePages::class)->title('newsletter', __('public.newsletter.title'))">
    <div class="mx-auto max-w-3xl px-4 py-12 sm:px-6 sm:py-16">
        <section class="relative overflow-hidden rounded-3xl bg-primary px-6 py-10 text-on-primary shadow-lg sm:px-10" data-test="newsletter">
            <div class="pointer-events-none absolute -end-16 -top-16 h-56 w-56 rounded-full bg-accent/25 blur-2xl" aria-hidden="true"></div>
            <span class="relative flex h-14 w-14 items-center justify-center rounded-2xl bg-accent text-on-accent shadow-sm">@svg('lucide-mail-plus', 'h-7 w-7', ['aria-hidden' => 'true'])</span>
            <h1 class="relative mt-5 font-display text-2xl font-bold sm:text-3xl">{{ $custom?->localized('title') ?: __('public.newsletter.heading', ['brand' => $brand]) }}</h1>
            @if ($intro = $custom ? $custom->localized('summary') : __('public.newsletter.intro'))
                <p class="relative mt-3 max-w-xl leading-relaxed text-on-primary/85">{{ $intro }}</p>
            @endif

            @if (session('newsletter'))
                <p role="status" class="relative mt-6 flex items-start gap-2 rounded-2xl bg-white/10 p-4 text-sm" data-test="newsletter-result">
                    @svg('lucide-circle-check', 'mt-0.5 h-5 w-5 shrink-0 text-accent', ['aria-hidden' => 'true']){{ __('public.newsletter.results.'.session('newsletter')) }}
                </p>
            @elseif ($user?->marketing_opt_in)
                <p class="relative mt-6 flex items-start gap-2 rounded-2xl bg-white/10 p-4 text-sm" data-test="newsletter-member-on">
                    @svg('lucide-circle-check', 'mt-0.5 h-5 w-5 shrink-0 text-accent', ['aria-hidden' => 'true'])
                    <span>{{ __('public.newsletter.member_on') }} <a href="{{ route('notifications.settings') }}" class="font-semibold underline">{{ __('ui.account_nav.notification_settings') }}</a></span>
                </p>
            @else
                <form method="POST" action="{{ route('newsletter.subscribe') }}" class="relative mt-6 space-y-3">
                    @csrf
                    <label for="newsletter-email" class="sr-only">{{ __('public.newsletter.email') }}</label>
                    <div class="flex flex-col gap-3 sm:flex-row">
                        <input id="newsletter-email" name="email" type="email" required autocomplete="email" dir="ltr" value="{{ old('email', $user?->email) }}" placeholder="{{ __('public.newsletter.email_placeholder') }}"
                               class="min-w-0 flex-1 rounded-xl border-0 bg-white px-4 py-3 text-gray-900 ring-1 ring-white/20 focus:ring-2 focus:ring-accent">
                        <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-xl bg-accent px-5 py-3 text-sm font-bold text-on-accent hover:brightness-95">
                            @svg('lucide-send', 'h-4 w-4 rtl:-scale-x-100', ['aria-hidden' => 'true']){{ __('public.newsletter.subscribe') }}
                        </button>
                    </div>
                    @error('email')<p class="text-sm text-red-200">{{ $message }}</p>@enderror
                    @error('recaptcha_token')<p class="text-sm text-red-200">{{ $message }}</p>@enderror
                    <x-recaptcha form="newsletter" />
                    <p class="text-xs text-on-primary/70">{{ __('public.newsletter.consent') }} <a href="{{ route('privacy') }}" class="underline">{{ __('ui.nav.privacy') }}</a></p>
                </form>
            @endif
        </section>

        @if ($custom)
            @if (filled($custom->localized('body')))
                <div class="public-surface-card public-content-prose prose dark:prose-invert prose-gray mt-8 max-w-none rounded-3xl border border-gray-200 p-6 prose-headings:font-display prose-a:text-brand-700 sm:p-8" data-test="custom-page-text">{!! $custom->html() !!}</div>
            @endif
        @else
        <ul class="mt-8 grid gap-4 sm:grid-cols-3">
            @foreach (['news' => 'megaphone', 'tips' => 'lightbulb', 'stop' => 'mail-x'] as $point => $icon)
                {{-- The icon beside the title, the words underneath. --}}
                <li class="rounded-3xl border border-gray-200 bg-white p-5 dark:bg-surface" data-test="newsletter-point">
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-800 to-brand-600 text-accent" aria-hidden="true">@svg('lucide-'.$icon, 'h-5 w-5')</span>
                        <h2 class="font-semibold text-gray-900">{{ __("public.newsletter.point_titles.{$point}") }}</h2>
                    </div>
                    <p class="mt-3 text-sm leading-relaxed text-gray-700">{{ __("public.newsletter.points.{$point}", ['brand' => app(\App\Branding\Branding::class)->name()]) }}</p>
                </li>
            @endforeach
        </ul>
        @endif
    </div>
</x-layouts.public>
