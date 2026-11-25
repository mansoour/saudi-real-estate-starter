@php
    $heading = $category ? $category->localized('name') : ($search !== '' ? __('blog.search_results', ['query' => $search]) : __('blog.all_posts'));
    $description = $category ? ($category->localized('description') ?: __('blog.section_description', ['section' => $heading])) : __('blog.all_posts_description');
    $base = $category ? $category->url() : route('blog.posts');
    $crumbs = [[__('blog.home'), url('/')], [__('blog.title'), route('blog.index')]];
    $crumbs[] = $category ? [$heading, $base] : [__('blog.all_posts'), $base];
@endphp
@include('blog._list-seo', [
    'heading' => $heading,
    'description' => $description,
    'canonical' => $base.($posts->currentPage() > 1 ? '?page='.$posts->currentPage() : ''),
    'crumbs' => $crumbs,
    'items' => $posts->getCollection(),
    'paginator' => $posts,
    // Search results are not pages of their own for search engines.
    'noindex' => $search !== '',
])

<x-layouts.public :title="$heading.($posts->currentPage() > 1 ? ' · '.__('blog.page', ['page' => $posts->currentPage()]) : '')">
    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8" data-test="blog-posts">
        <nav aria-label="{{ __('blog.breadcrumb') }}" class="text-sm text-gray-500">
            <ol class="flex flex-wrap items-center gap-1">
                <li><a href="{{ url('/') }}" class="hover:text-gray-900">{{ __('blog.home') }}</a></li>
                <li aria-hidden="true">/</li>
                <li><a href="{{ route('blog.index') }}" class="hover:text-gray-900">{{ __('blog.title') }}</a></li>
                @if ($category)
                    <li aria-hidden="true">/</li>
                    <li><a href="{{ route('blog.categories') }}" class="hover:text-gray-900">{{ __('blog.sections') }}</a></li>
                @endif
            </ol>
        </nav>

        <x-public-page-heading class="mt-4" :title="$heading" :intro="$description" illustration="blog">
            <div class="public-heading-actions">@include('blog._search')</div>
        </x-public-page-heading>

        <div class="mt-10 grid gap-10 lg:grid-cols-[1fr_18rem]">
            <div class="min-w-0">
                @if ($posts->isEmpty())
                    <p class="rounded-xl border border-dashed border-gray-300 p-8 text-center text-gray-500">{{ $search !== '' ? __('blog.no_results') : __('blog.empty') }}</p>
                @else
                    <ul class="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($posts as $post)
                            <li>@include('blog._card', ['post' => $post])</li>
                        @endforeach
                    </ul>
                    <div class="mt-10">{{ $posts->links() }}</div>
                @endif
            </div>

            @include('blog._sidebar')
        </div>
    </div>
</x-layouts.public>
