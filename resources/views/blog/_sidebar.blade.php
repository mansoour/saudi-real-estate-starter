{{-- The blog lists' side column: the sections with their post counts, and the most read posts. --}}
<aside class="side-layout-side space-y-6 lg:sticky lg:top-24" aria-label="{{ __('blog.sidebar') }}">
    @if ($sections->isNotEmpty())
        <section class="blog-side-card rounded-3xl p-6">
            <h2 class="flex items-center gap-2 font-display font-bold text-gray-900">@svg('lucide-folder', 'h-4 w-4 text-brand-600', ['aria-hidden' => 'true']) {{ __('blog.sections') }}</h2>
            <ul class="mt-3 space-y-1 text-sm">
                @foreach ($sections as $section)
                    <li>
                        <a href="{{ $section->url() }}" class="flex items-center justify-between rounded-lg px-2 py-1.5 text-gray-700 hover:bg-white/70 hover:text-brand-700" @if (($category ?? null)?->is($section)) aria-current="page" @endif>
                            <span>{{ $section->localized('name') }}</span>
                            <span class="rounded-full bg-white px-2 text-xs tabular-nums text-brand-700 ring-1 ring-amber-200/70">{{ $section->posts_count }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            <a href="{{ route('blog.categories') }}" class="mt-3 inline-block text-sm font-medium text-brand-700 hover:underline">{{ __('blog.all_sections') }}</a>
        </section>
    @endif

    @if ($popular->isNotEmpty())
        <section class="blog-side-card rounded-3xl p-6" data-test="blog-popular">
            <h2 class="flex items-center gap-2 font-display font-bold text-gray-900">@svg('lucide-flame', 'h-4 w-4 text-brand-600', ['aria-hidden' => 'true']) {{ __('blog.most_read') }}</h2>
            <ol class="mt-3 space-y-3">
                @foreach ($popular as $item)
                    <li class="flex gap-3" lang="{{ $item->locale }}">
                        <span class="font-display text-2xl font-bold leading-none text-brand-800" aria-hidden="true">{{ $loop->iteration }}</span>
                        <a href="{{ $item->url() }}" class="text-sm font-medium leading-snug text-gray-800 hover:text-brand-700">{{ $item->title }}</a>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif
</aside>
