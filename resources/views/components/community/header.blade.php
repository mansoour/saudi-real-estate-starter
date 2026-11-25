{{-- Community page header: breadcrumbs, title, search and the new-thread button. --}}
@props(['title', 'crumbs' => [], 'intro' => null, 'newThreadUrl' => null, 'page' => null])
<div class="mx-auto max-w-6xl px-4 pt-10 sm:px-6 lg:px-8">
    <x-public-page-heading :page="$page" :title="$title" :intro="$intro" illustration="community">
        <x-slot:eyebrow>
        <nav aria-label="{{ __('community.breadcrumbs') }}" class="mb-3 text-sm text-gray-500">
            <ol class="flex flex-wrap items-center gap-1">
                <li><a href="{{ route('community.index') }}" class="hover:text-gray-900">{{ __('community.title') }}</a></li>
                @foreach ($crumbs as $label => $url)
                    <li class="flex items-center gap-1">
                        @svg('lucide-chevron-right', 'h-3.5 w-3.5 rtl:rotate-180', ['aria-hidden' => 'true'])
                        <a href="{{ $url }}" class="hover:text-gray-900">{{ $label }}</a>
                    </li>
                @endforeach
            </ol>
        </nav>
        </x-slot:eyebrow>
        <div class="public-heading-actions">
            <div class="flex flex-wrap items-center gap-2">
                {{-- A visible button for phones (no Enter key in sight); the keyboard's key also reads "Search". --}}
                <form method="GET" action="{{ route('community.search') }}" role="search" class="flex items-stretch" data-test="community-search">
                    <label for="community-search" class="sr-only">{{ __('community.search.label') }}</label>
                    <input id="community-search" name="q" type="search" enterkeyhint="search" value="{{ request()->routeIs('community.search') ? request('q') : '' }}" maxlength="100"
                           placeholder="{{ __('community.search.placeholder') }}"
                           class="min-h-11 w-48 max-w-full rounded-s-xl border-gray-300 text-sm focus:border-brand-500 focus:ring-brand-500 sm:w-56">
                    <button type="submit" class="-ms-px inline-flex min-h-11 min-w-11 items-center justify-center rounded-e-xl bg-primary px-3 text-on-primary hover:brightness-110 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500" aria-label="{{ __('community.search.submit') }}" title="{{ __('community.search.submit') }}">
                        @svg('lucide-search', 'h-4 w-4', ['aria-hidden' => 'true'])
                    </button>
                </form>
                @if ($newThreadUrl)
                    <a href="{{ $newThreadUrl }}" class="public-heading-button public-heading-button--primary" data-test="new-thread">
                        @svg('lucide-plus', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('community.new_thread') }}
                    </a>
                @endif
            </div>
        </div>
        {{ $slot }}
    </x-public-page-heading>
</div>
