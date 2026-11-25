@php
    $settings = app(\App\Settings\SettingsService::class);
    $storeUrl = $settings->get('extension.store_url');
@endphp
<x-layouts.public :title="app(\App\Support\SitePages::class)->title('chrome-extension', __('public.extension.title'))">
    <div class="public-canvas">
    <div class="mx-auto max-w-6xl space-y-12 px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
        <x-public-page-heading page="chrome-extension" :title="__('public.extension.title')" :intro="__('public.extension.intro')" icon="chrome" illustration="extension">
            <div class="public-heading-actions">
                @if ($storeUrl)
                    <a href="{{ $storeUrl }}" target="_blank" rel="noopener" class="public-heading-button public-heading-button--primary" data-test="extension-store">
                        @svg('lucide-chrome', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('public.extension.add') }}
                    </a>
                @else
                    <span class="inline-flex items-center gap-2 rounded-full bg-accent/25 px-4 py-2 text-sm font-semibold text-brand-800" data-test="extension-status">@svg('lucide-chrome', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('public.extension.soon') }}</span>
                @endif
                @auth
                    <a href="{{ route('dashboard', ['path' => 'devices']) }}" class="public-heading-button public-heading-button--secondary">{{ __('public.extension.link_account') }}</a>
                @endauth
            </div>
        </x-public-page-heading>

        <x-extension-video />

        {{-- The page's own text; a custom version (Admin → Pages) replaces it. --}}
        @unless (app(\App\Support\SitePages::class)->custom('chrome-extension'))
        <section aria-labelledby="extension-features-title" data-test="extension-features">
            <x-public-section-title id="extension-features-title" icon="sparkles" class="text-2xl sm:text-3xl">{{ __('public.extension.features_title') }}</x-public-section-title>
            <ul class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach (['steps' => 'list-checks', 'alerts' => 'bell-ring', 'usage' => 'gauge', 'languages' => 'languages', 'updates' => 'refresh-cw', 'safe' => 'shield-check'] as $feature => $icon)
                    @php
                        $tone = ['from-brand-700 to-brand-500', 'from-brand-600 to-accent', 'from-brand-800 to-brand-500', 'from-brand-600 to-accent', 'from-brand-800 to-brand-500', 'from-brand-800 to-brand-500'][$loop->index % 6];
                    @endphp
                    {{-- The icon beside the title, the description underneath at full width. --}}
                    <li data-reveal style="--reveal-delay: {{ ($loop->index % 3) * 70 }}ms" class="flex flex-col rounded-3xl border border-gray-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md dark:bg-surface" data-test="extension-feature">
                        <div class="flex items-center gap-3">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br {{ $tone }} text-white shadow-sm" aria-hidden="true">@svg('lucide-'.$icon, 'h-5 w-5')</span>
                            <h3 class="font-bold leading-snug text-brand-700">{{ __("public.extension.features.{$feature}.title") }}</h3>
                        </div>
                        <p class="mt-3 text-sm leading-relaxed text-gray-600">{{ __("public.extension.features.{$feature}.body") }}</p>
                    </li>
                @endforeach
            </ul>
        </section>

        <section aria-labelledby="extension-how-title">
            <x-public-section-title id="extension-how-title" icon="footprints" class="text-2xl sm:text-3xl">{{ __('public.extension.how_title') }}</x-public-section-title>
            <ol class="mt-6 grid gap-4 md:grid-cols-3">
                @foreach (\App\Support\CopyKeys::of('public.extension.how') as $step)
                    <li data-reveal class="relative flex items-start gap-4 overflow-hidden rounded-3xl bg-gradient-to-br from-brand-800 to-brand-600 p-5 text-white shadow-sm">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-accent font-display text-lg font-bold text-brand-900" aria-hidden="true">{{ $loop->iteration }}</span>
                        <p class="flex-1 leading-relaxed text-white/90">{{ __("public.extension.how.{$step}") }}</p>
                    </li>
                @endforeach
            </ol>
        </section>

        <section aria-labelledby="extension-permissions-title" class="grid gap-6 lg:grid-cols-3" data-test="extension-permissions">
            <div class="public-surface-card rounded-3xl p-6 sm:p-8 lg:col-span-2">
                <x-public-section-title id="extension-permissions-title" icon="key-round" class="text-xl sm:text-2xl">{{ __('public.extension.permissions_title') }}</x-public-section-title>
                <p class="mt-2 text-sm leading-relaxed text-gray-600">{{ __('public.extension.permissions_intro') }}</p>
                <dl class="card-text divide-y divide-gray-100 !py-1">
                    @php
                        $permissionIcons = ['storage' => 'database', 'alarms' => 'clock', 'notifications' => 'bell-ring', 'site' => 'globe'];
                    @endphp
                    @foreach (\App\Support\CopyKeys::of('public.extension.permissions') as $permission)
                        <div class="flex items-center gap-3 py-3">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-accent/25 text-brand-700" aria-hidden="true">@svg('lucide-'.($permissionIcons[$permission] ?? 'shield-check'), 'h-4 w-4')</span>
                            <div class="grid flex-1 gap-1 sm:grid-cols-3 sm:gap-4">
                                <dt class="font-semibold text-gray-900">{{ __("public.extension.permissions.{$permission}.title") }}</dt>
                                <dd class="text-sm leading-relaxed text-gray-600 sm:col-span-2">{{ __("public.extension.permissions.{$permission}.body") }}</dd>
                            </div>
                        </div>
                    @endforeach
                </dl>
            </div>
            <div class="relative flex flex-col self-start overflow-hidden rounded-3xl bg-primary p-6 text-on-primary sm:p-8">
                <div class="pointer-events-none absolute -end-16 -top-16 h-48 w-48 rounded-full bg-accent/25 blur-2xl" aria-hidden="true"></div>
                <x-public-section-title icon="shield-check" dark class="relative text-xl">{{ __('public.extension.never_title') }}</x-public-section-title>
                <ul class="relative mt-4 space-y-3">
                    @foreach (\App\Support\CopyKeys::of('public.extension.never') as $item)
                        <li class="flex gap-3 text-sm leading-relaxed">@svg('lucide-ban', 'mt-0.5 h-4 w-4 shrink-0 text-accent', ['aria-hidden' => 'true']){{ __("public.extension.never.{$item}") }}</li>
                    @endforeach
                </ul>
                <a href="{{ route('privacy') }}#extension" class="relative mt-6 inline-flex items-center gap-1 text-sm font-semibold text-accent underline-offset-4 hover:underline">{{ __('public.extension.privacy_link') }} @svg('lucide-arrow-right', 'h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</a>
            </div>
        </section>
        @endunless

        <div class="flex flex-wrap items-center justify-between gap-4 rounded-3xl bg-primary p-6 text-sm leading-relaxed text-on-primary">
            <p class="flex items-center gap-2">@svg('lucide-smartphone', 'h-4 w-4 shrink-0 text-accent', ['aria-hidden' => 'true']){{ __('public.extension.mobile') }}</p>
            @guest
                <a href="{{ route('register') }}" class="font-semibold text-accent underline">{{ __('public.extension.notify') }}</a>
            @endguest
        </div>
    </div>
    </div>
</x-layouts.public>
