@props(['document'])

@php
    $base = "legal.{$document}";
    $title = __("{$base}.title");
    $sections = \App\Support\CopyKeys::of("{$base}.sections");
    /** An icon for each section, by its key. */
    $icons = ['who' => 'building-2', 'collect' => 'database', 'before_account' => 'user-plus', 'use' => 'settings-2', 'ai' => 'sparkles', 'providers' => 'server', 'cookies' => 'cookie', 'sharing' => 'share-2', 'security' => 'shield-check', 'children' => 'baby', 'retention' => 'archive', 'rights' => 'user-check', 'changes' => 'history', 'service' => 'graduation-cap', 'decisions' => 'scale', 'information' => 'file-check', 'account' => 'user-round', 'content' => 'file-text', 'reviews' => 'star', 'plans' => 'credit-card', 'availability' => 'activity', 'liability' => 'triangle-alert', 'ending' => 'log-out', 'law' => 'landmark', 'scope' => 'receipt', 'eligibility' => 'circle-check', 'usage' => 'gauge', 'not_eligible' => 'circle-x', 'errors' => 'bug', 'request' => 'send', 'timeline' => 'clock', 'effect' => 'refresh-cw', 'cancellation' => 'calendar-x', 'necessary' => 'cookie', 'storage' => 'hard-drive', 'third_party' => 'globe', 'choices' => 'sliders-horizontal', 'listings' => 'building-2', 'requests' => 'inbox', 'brokerage' => 'handshake', 'owners' => 'house-plus', 'valuations' => 'calculator'];
    $tones = ['from-brand-800 to-brand-600 text-accent', 'from-accent to-brand-300 text-brand-900', 'from-brand-800 to-brand-500 text-amber-800'];
    $date = \Illuminate\Support\Carbon::parse(config('saas.legal.updated_on'))->locale(app()->getLocale())->translatedFormat('j F Y');
@endphp

<x-layouts.public :title="$title">
    <article class="public-document-shell mx-auto max-w-6xl px-4 py-12 sm:px-6 lg:px-8">
        <x-public-page-heading :title="$title" :intro="__($base.'.intro')" icon="shield-check" :illustration="$document === 'cookies' ? 'privacy' : $document">
        <p class="mt-5 text-sm text-gray-500">{{ __('public.legal.updated', ['date' => $date]) }}</p>
        </x-public-page-heading>

        @if (config('saas.legal.draft'))
            <div role="note" class="mt-6 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900" data-test="draft-notice">
                <p class="font-semibold">{{ __('public.legal.draft_title') }}</p>
                <p class="mt-1">{{ __('public.legal.draft_notice') }}</p>
            </div>
        @endif

        <div class="mt-8 grid items-start gap-6 lg:grid-cols-[16rem_minmax(0,1fr)]">
        <nav aria-labelledby="contents-title" class="blog-side-card rounded-3xl p-6 text-sm lg:sticky lg:top-24">
            <h2 id="contents-title" class="flex items-center gap-2 font-display font-bold text-gray-900">@svg('lucide-list', 'h-4 w-4 text-brand-700', ['aria-hidden' => 'true']){{ __('public.legal.contents') }}</h2>
            <ol class="mt-4 list-decimal space-y-3 ps-5">
                @foreach ($sections as $section)
                    <li><a href="#{{ $section }}" class="text-brand-700 underline">{{ __("{$base}.sections.{$section}.title") }}</a></li>
                @endforeach
            </ol>
        </nav>

        <div class="min-w-0 space-y-5">
        @foreach ($sections as $section)
            <section id="{{ $section }}" class="public-surface-card scroll-mt-24 rounded-3xl border border-gray-200 p-6 sm:p-8">
                <h2 class="flex items-center gap-3 font-display text-xl font-bold text-gray-900">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br {{ $tones[$loop->index % 3] }} shadow-sm" aria-hidden="true">@svg('lucide-'.($icons[$section] ?? 'file-text'), 'h-5 w-5', ['aria-hidden' => 'true'])</span>
                    <span>{{ __("{$base}.sections.{$section}.title") }}</span>
                </h2>
                <p class="mt-4 leading-loose text-gray-700">{{ __("{$base}.sections.{$section}.body") }}</p>
                @php($items = \App\Support\CopyKeys::of("{$base}.sections.{$section}.items"))
                @if ($items !== [])
                    <ul class="mt-4 list-disc space-y-3 ps-5 leading-relaxed text-gray-700">
                        @foreach ($items as $item)
                            {{-- A cookie's name in «…» shows as code, left to right, so it reads the same in Arabic. --}}
                            <li>{!! preg_replace('/«([A-Za-z0-9_\-…]+)»/u', '<code dir="ltr" class="rounded-md bg-brand-50 px-1.5 py-0.5 text-[0.85em] font-semibold text-brand-800">$1</code>', e(__("{$base}.sections.{$section}.items.{$item}"))) !!}</li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endforeach
        @if ($document === 'refunds')
            <div class="flex justify-end">
            <a href="{{ route('contact', ['topic' => 'refund']) }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-primary px-5 py-3 text-sm font-medium text-on-primary hover:bg-primary/90">{{ __('public.help.contact_cta') }} @svg('lucide-arrow-right', 'button-arrow button-arrow--right h-4 w-4 rtl:rotate-180', ['aria-hidden' => 'true'])</a>
            </div>
        @endif
        </div>
        </div>
    </article>
</x-layouts.public>
