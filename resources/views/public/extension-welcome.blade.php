{{-- Opened by the extension itself: just installed (how to link it), or updated to a new major version (what is new). --}}
<x-layouts.public :title="$updated ? __('public.extension.welcome.updated_title', ['version' => $updated]) : __('public.extension.welcome.installed_title')">
    @push('head')<meta name="robots" content="noindex, follow">@endpush
    <div class="public-canvas">
        <div class="mx-auto max-w-4xl space-y-8 px-4 py-10 sm:px-6 sm:py-14">
            <section class="rounded-3xl bg-gradient-to-br from-brand-800 to-brand-600 p-6 text-white shadow-sm sm:p-10" data-test="extension-welcome">
                <h1 class="flex items-center gap-3 font-display text-2xl font-bold sm:text-3xl">@svg('lucide-party-popper', 'h-7 w-7 shrink-0 text-accent', ['aria-hidden' => 'true']){{ $updated ? __('public.extension.welcome.updated_title', ['version' => $updated]) : __('public.extension.welcome.installed_title') }}</h1>
                <p class="mt-3 max-w-2xl leading-relaxed text-white/90">{{ $updated ? __('public.extension.welcome.updated_intro') : __('public.extension.welcome.installed_intro') }}</p>

                @if ($updated)
                    <ul class="mt-6 grid gap-3 sm:grid-cols-2">
                        @foreach (['steps', 'alerts', 'usage', 'settings'] as $item)
                            <li class="flex items-start gap-2 rounded-2xl bg-white/10 p-4 text-sm leading-relaxed">@svg('lucide-check', 'mt-0.5 h-4 w-4 shrink-0 text-accent', ['aria-hidden' => 'true']){{ __("public.extension.welcome.new.{$item}") }}</li>
                        @endforeach
                    </ul>
                @else
                    <ol class="mt-6 grid gap-3 md:grid-cols-3">
                        @foreach (['account', 'open', 'approve'] as $step)
                            <li class="flex items-start gap-3 rounded-2xl bg-white/10 p-4">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-accent font-bold text-brand-900" aria-hidden="true">{{ $loop->iteration }}</span>
                                <span class="text-sm leading-relaxed">{{ __("public.extension.welcome.steps.{$step}") }}</span>
                            </li>
                        @endforeach
                    </ol>
                @endif

                <div class="mt-6 flex flex-wrap gap-3">
                    @auth
                        <a href="{{ route('dashboard', ['path' => 'devices']) }}" class="rounded-full bg-accent px-5 py-2 text-sm font-semibold text-brand-900 hover:bg-accent/90" data-test="welcome-link">{{ __('public.extension.welcome.link') }}</a>
                    @else
                        <a href="{{ route('register') }}" class="rounded-full bg-accent px-5 py-2 text-sm font-semibold text-brand-900 hover:bg-accent/90">{{ __('public.extension.welcome.register') }}</a>
                        <a href="{{ route('login') }}" class="rounded-full bg-white/15 px-5 py-2 text-sm font-semibold text-white hover:bg-white/25">{{ __('public.extension.welcome.sign_in') }}</a>
                    @endauth
                    <a href="{{ route('extension') }}" class="rounded-full px-5 py-2 text-sm font-semibold text-white underline-offset-4 hover:underline">{{ __('public.extension.welcome.more') }}</a>
                </div>
                <p class="mt-5 flex items-center gap-2 text-xs text-white/80">@svg('lucide-keyboard', 'h-4 w-4 shrink-0', ['aria-hidden' => 'true']){{ __('public.extension.welcome.shortcut') }}</p>
            </section>

            <x-extension-video id="welcome-video-title" test="welcome-video" size="text-2xl" />
        </div>
    </div>
</x-layouts.public>
