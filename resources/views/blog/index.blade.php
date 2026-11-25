@php
    $featured = $latest->first();
    $recent = $latest->slice(1);
@endphp
@include('blog._list-seo', [
    'heading' => __('blog.title'),
    'description' => __('blog.description'),
    'canonical' => route('blog.index'),
    'crumbs' => [[__('blog.home'), url('/')], [__('blog.title'), route('blog.index')]],
    'items' => $latest,
])

<x-layouts.public :title="app(\App\Support\SitePages::class)->title('blog', __('blog.meta_title'))">
    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8" data-test="blog-index">
        <x-public-page-heading page="blog" :title="__('blog.heading')" :intro="__('blog.description')" illustration="blog">
            <x-slot:eyebrow><p class="mb-2 text-sm font-semibold text-brand-700">{{ __('blog.kicker') }}</p></x-slot:eyebrow>
            <div class="public-heading-actions">
                @include('blog._search')
                <a href="{{ route('blog.posts') }}" class="public-heading-button public-heading-button--primary">{{ __('blog.all_posts') }}</a>
                <a href="{{ route('blog.categories') }}" class="public-heading-button public-heading-button--secondary">{{ __('blog.all_sections') }}</a>
            </div>
        </x-public-page-heading>

        @if (! $featured)
            <p class="mt-10 rounded-xl border border-dashed border-gray-300 p-8 text-center text-gray-500">{{ __('blog.empty') }}</p>
        @else
            <div class="mt-8 grid items-start gap-10 lg:grid-cols-[minmax(0,1fr)_18rem] lg:gap-8">
                <div class="side-layout-main min-w-0 lg:space-y-10">
                    <section aria-labelledby="featured-title">
                        <h2 id="featured-title" class="sr-only">{{ __('blog.featured') }}</h2>
                        @include('blog._card', ['post' => $featured, 'large' => true])
                    </section>

                    @if ($recent->isNotEmpty())
                        <section aria-labelledby="latest-title">
                            <div class="flex items-end justify-between gap-3">
                                <h2 id="latest-title" class="font-display text-2xl font-bold text-gray-900">{{ __('blog.latest') }}</h2>
                                <a href="{{ route('blog.posts') }}" class="text-sm font-medium text-brand-700 hover:underline">{{ __('blog.view_all') }}</a>
                            </div>
                            <ul class="mt-5 grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
                                @foreach ($recent as $post)
                                    <li>@include('blog._card', ['post' => $post])</li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    @foreach ($categories as $category)
                        <section aria-labelledby="section-{{ $category->slug }}" data-test="blog-section">
                            <div class="flex flex-wrap items-end justify-between gap-3 border-b border-gray-200 pb-3">
                                <div class="max-w-2xl">
                                    <h2 id="section-{{ $category->slug }}" class="font-display text-2xl font-bold text-gray-900">
                                        <a href="{{ $category->url() }}" class="hover:text-brand-700">{{ $category->localized('name') }}</a>
                                    </h2>
                                    @if ($category->localized('description'))
                                        <p class="mt-1 text-sm text-gray-600">{{ $category->localized('description') }}</p>
                                    @endif
                                </div>
                                <a href="{{ $category->url() }}" class="text-sm font-medium text-brand-700 hover:underline">{{ __('blog.view_section', ['section' => $category->localized('name')]) }}</a>
                            </div>
                            <ul class="mt-5 grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
                                @foreach ($category->latest as $post)
                                    <li>@include('blog._card', ['post' => $post])</li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                </div>

                @include('blog._sidebar')
            </div>
        @endif
    </div>
</x-layouts.public>
