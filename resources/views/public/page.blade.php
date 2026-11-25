<x-layouts.public :title="$page->localized('title')">
    <article class="public-document-shell mx-auto max-w-5xl px-4 py-12 sm:px-6 lg:px-8" data-test="page">
        <x-public-page-heading :title="$page->localized('title')" :intro="$page->localized('summary')" :illustration="in_array($page->slug, ['about', 'help', 'privacy', 'terms', 'refunds', 'cookies'], true) ? $page->slug : 'document'">
            <p class="mt-5 text-sm text-gray-500">{{ __('public.page_updated', ['date' => $page->updated_at->timezone(config('saas.business_timezone'))->format('Y-m-d')]) }}</p>
        </x-public-page-heading>
        <div class="public-surface-card public-content-prose prose dark:prose-invert prose-gray mt-8 max-w-none rounded-3xl border border-gray-200 p-6 prose-headings:font-display prose-a:text-brand-700 sm:p-8">
            {!! $page->html() !!}
        </div>
    </article>
</x-layouts.public>
