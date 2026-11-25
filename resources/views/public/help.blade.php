<x-layouts.public :title="__('public.help.title')">
    <section class="public-document-shell mx-auto max-w-6xl px-4 py-12 sm:px-6 lg:px-8">
        <x-public-page-heading :title="__('public.help.title')" :intro="__('public.help.intro')" icon="circle-help" illustration="help">
            <div class="public-heading-actions">
                <a href="{{ route('contact') }}" class="public-heading-button public-heading-button--primary">{{ __('public.help.contact_cta') }} @svg('lucide-arrow-right', 'button-arrow button-arrow--right h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</a>
                @if (app(\App\Support\SitePages::class)->url('community'))
                <a href="{{ route('community.categories.show', 'help') }}" class="public-heading-button public-heading-button--secondary">{{ __('ui.community_support') }}</a>
                @endif
            </div>
        </x-public-page-heading>

        @php
            $settings = app(\App\Settings\SettingsService::class);
            $whatsapp = $settings->get('engagement.whatsapp_enabled') ? $settings->get('engagement.whatsapp_number') : null;
            $greeting = (array) $settings->get('engagement.whatsapp_message');
            $greeting = $greeting[app()->getLocale()] ?? __('ui.whatsapp.message');
        @endphp
        <div class="mt-8 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        @php($faqs = \App\Models\Faq::query()->shown()->get())
        {{-- The questions as FAQ markup, so search results can show them. --}}
        <x-structured-data :items="[
            \App\Support\StructuredData::faq($faqs->map(fn ($faq) => [$faq->localized('question'), $faq->localized('answer')])),
            \App\Support\StructuredData::breadcrumbs([[__('public.help.title'), route('help')]]),
        ]" />
        <div class="public-surface-card overflow-hidden rounded-3xl border border-gray-200" data-accordion>
            @foreach ($faqs as $faq)
                <details class="home-faq-row group" name="help-faq" data-test="faq" data-animate>
                    <summary class="home-faq-summary flex cursor-pointer list-none items-center justify-between gap-4 p-6 font-semibold text-gray-900">
                        <span>{{ $faq->localized('question') }}</span>
                        <span class="home-faq-toggle flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-gray-400 text-gray-600" aria-hidden="true">
                            @svg('lucide-plus', 'h-4 w-4 group-open:hidden', ['aria-hidden' => 'true'])
                            @svg('lucide-minus', 'hidden h-4 w-4 group-open:block', ['aria-hidden' => 'true'])
                        </span>
                    </summary>
                    <div><p class="whitespace-pre-line px-6 pb-6 text-sm leading-loose text-gray-600">{{ $faq->localized('answer') }}</p></div>
                </details>
            @endforeach
        </div>

        {{-- Still need help: the contact form, WhatsApp when it is on, and how soon we reply. --}}
        <aside class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-brand-900 to-brand-700 p-6 text-white lg:sticky lg:top-24" data-test="help-contact">
            <div class="pointer-events-none absolute -end-12 -top-12 h-40 w-40 rounded-full bg-accent/20 blur-2xl" aria-hidden="true"></div>
            <span class="relative flex h-11 w-11 items-center justify-center rounded-2xl bg-accent text-brand-900" aria-hidden="true">@svg('lucide-life-buoy', 'h-5 w-5')</span>
            <h2 class="relative mt-4 font-display text-xl font-bold">{{ __('public.help.need_help.title') }}</h2>
            <p class="relative mt-2 text-sm leading-relaxed text-white/80">{{ __('public.help.need_help.text') }}</p>
            <div class="relative mt-5 space-y-2">
                <a href="{{ route('contact') }}" class="flex items-center justify-center gap-2 rounded-xl bg-accent px-4 py-2.5 text-sm font-semibold text-brand-900 hover:bg-accent/90">@svg('lucide-mail', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('public.help.need_help.form') }}</a>
                @if (filled($whatsapp))
                    <a href="https://wa.me/{{ ltrim($whatsapp, '+') }}?text={{ rawurlencode($greeting) }}" target="_blank" rel="noopener noreferrer" class="flex items-center justify-center gap-2 rounded-xl bg-white/10 px-4 py-2.5 text-sm font-semibold text-white ring-1 ring-white/20 hover:bg-white/15" data-test="help-whatsapp">@svg('lucide-message-circle', 'h-4 w-4 text-accent', ['aria-hidden' => 'true']){{ __('public.help.need_help.whatsapp') }}</a>
                @endif
            </div>
            <p class="relative mt-4 flex items-center gap-2 text-xs text-white/70">@svg('lucide-clock', 'h-3.5 w-3.5 text-accent', ['aria-hidden' => 'true']){{ __('public.help.need_help.reply_time') }}</p>
        </aside>
        </div>

    </section>
</x-layouts.public>
