@include('blog._list-seo', [
    'heading' => __('blog.sections'),
    'description' => __('blog.sections_description'),
    'canonical' => route('blog.categories'),
    'crumbs' => [[__('blog.home'), url('/')], [__('blog.title'), route('blog.index')], [__('blog.sections'), route('blog.categories')]],
    'items' => $categories->pluck('newest')->filter(),
])

<x-layouts.public :title="__('blog.sections')">
    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8" data-test="blog-categories">
        <nav aria-label="{{ __('blog.breadcrumb') }}" class="text-sm text-gray-500">
            <ol class="flex flex-wrap items-center gap-1">
                <li><a href="{{ url('/') }}" class="hover:text-gray-900">{{ __('blog.home') }}</a></li>
                <li aria-hidden="true">/</li>
                <li><a href="{{ route('blog.index') }}" class="hover:text-gray-900">{{ __('blog.title') }}</a></li>
            </ol>
        </nav>

        <x-public-page-heading class="mt-6" :title="__('blog.sections')" :intro="__('blog.sections_description')" icon="folder-open" illustration="blog">
            <div class="public-heading-actions">@include('blog._search')</div>
        </x-public-page-heading>

        <div class="mt-8 grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_18rem]">
            <ul class="grid min-w-0 content-start gap-6 sm:grid-cols-2">
                @forelse ($categories as $category)
                    @php($tone = ['from-brand-700 to-brand-500', 'from-brand-600 to-accent', 'from-brand-800 to-brand-500', 'from-brand-800 to-brand-500'][$loop->index % 4])
                    <li class="public-surface-card flex flex-col rounded-3xl border border-gray-200 p-6 shadow-sm transition hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-md" data-test="category-card">
                        <span class="mb-5 flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br {{ $tone }} text-white shadow-sm" aria-hidden="true">@svg('lucide-folder-open', 'h-5 w-5', ['aria-hidden' => 'true'])</span>
                        <div class="flex items-start justify-between gap-3">
                            <h2 class="font-display text-xl font-bold text-gray-900"><a href="{{ $category->url() }}" class="hover:text-brand-700">{{ $category->localized('name') }}</a></h2>
                            <span class="shrink-0 rounded-full bg-brand-50 px-2.5 py-0.5 text-xs font-medium text-brand-700">{{ trans_choice('blog.post_count', $category->posts_count, ['count' => $category->posts_count]) }}</span>
                        </div>
                        @if ($category->localized('description'))
                            <p class="mt-3 flex-1 text-sm leading-relaxed text-gray-600">{{ $category->localized('description') }}</p>
                        @endif
                        @if ($category->newest)
                            <p class="mt-4 border-t border-gray-100 pt-3 text-sm">
                                <span class="text-gray-500">{{ __('blog.newest') }}:</span>
                                <a href="{{ $category->newest->url() }}" class="font-medium text-gray-800 hover:text-brand-700" lang="{{ $category->newest->locale }}">{{ $category->newest->title }}</a>
                            </p>
                        @endif
                        <a href="{{ $category->url() }}" class="mt-4 text-sm font-medium text-brand-700 hover:underline">{{ __('blog.view_section', ['section' => $category->localized('name')]) }}</a>
                    </li>
                @empty
                    <li class="rounded-xl border border-dashed border-gray-300 p-8 text-center text-gray-500 sm:col-span-2">{{ __('blog.empty') }}</li>
                @endforelse
            </ul>

            @include('blog._sidebar')
        </div>
    </div>
</x-layouts.public>
