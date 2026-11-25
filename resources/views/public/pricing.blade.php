<x-layouts.public :title="app(\App\Support\SitePages::class)->title('pricing', __('public.pricing.title'))">
    <section class="public-document-shell mx-auto max-w-6xl px-4 py-12 sm:px-6 lg:px-8">
        <x-public-page-heading page="pricing" :title="__('public.pricing.title')" :intro="__('public.pricing.intro')" icon="badge-check" illustration="pricing" />

        @php($plans = \App\Models\Plan::query()->where('is_public', true)->ordered()->with('features')->get())
        @if (session('trial-status') === 'unavailable')
            <p role="status" class="mt-6 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900" data-test="trial-unavailable">{{ __('billing.trial.unavailable') }}</p>
        @endif
        <div class="mt-8">
            @include('public._plan-cards', ['plans' => $plans, 'foldFeatures' => false])
        </div>

        {{-- The page's own notes; a custom version (Admin → Pages) replaces them. --}}
        @unless (app(\App\Support\SitePages::class)->custom('pricing'))
        <section id="subscriptions" class="mt-8 scroll-mt-24 rounded-3xl border border-gray-200 bg-brand-50 p-6 sm:p-8" aria-labelledby="subscriptions-title">
            <h2 id="subscriptions-title" class="text-xl font-semibold text-gray-900">{{ __('public.pricing.subscriptions.title') }}</h2>
            <p class="mt-3 text-gray-700">{{ __('public.pricing.subscriptions.intro') }}</p>
            <ul class="mt-2 list-disc space-y-1 ps-5 text-gray-700">
                @foreach (\App\Support\CopyKeys::of('public.pricing.subscriptions.items') as $item)
                    <li>{{ __("public.pricing.subscriptions.items.{$item}") }}</li>
                @endforeach
            </ul>
            <div class="mt-5 flex flex-wrap gap-3" data-test="subscription-links">
                <a href="{{ route('refunds') }}" class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2.5 text-sm font-medium text-on-primary hover:bg-brand-700">
                    @svg('lucide-receipt', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('public.pricing.subscriptions.refunds') }}
                </a>
                <a href="{{ route('terms') }}" class="inline-flex items-center gap-2 rounded-md bg-white px-4 py-2.5 text-sm font-medium text-brand-700 ring-1 ring-brand-200 hover:bg-brand-50">
                    @svg('lucide-file-text', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('public.pricing.subscriptions.terms') }}
                </a>
            </div>
        </section>
        @endunless
    </section>
</x-layouts.public>
