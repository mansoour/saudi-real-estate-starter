{{-- The blog's search, in the page heading: posts by title or words. --}}
<form method="GET" action="{{ route('blog.posts') }}" role="search" class="public-heading-search relative" data-test="blog-search">
    <label for="blog-search" class="sr-only">{{ __('blog.search') }}</label>
    <span class="pointer-events-none absolute inset-y-0 start-3 flex items-center text-gray-400">@svg('lucide-search', 'h-4 w-4', ['aria-hidden' => 'true'])</span>
    <input id="blog-search" type="search" name="q" value="{{ $search ?? '' }}" placeholder="{{ __('blog.search_placeholder') }}" maxlength="100"
           class="min-h-11 w-72 max-w-full rounded-xl border-gray-300 ps-9 text-sm focus:border-brand-500 focus:ring-brand-500">
</form>
