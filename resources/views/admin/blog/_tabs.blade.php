{{-- The blog administration's sections: posts, article ideas (with how many AI is writing), blog sections, comments (with how many wait for review), moving posts between sites and the cover studio. --}}
@php
    $pendingComments = \App\Models\BlogComment::query()->where('status', 'pending')->count();
    $writingIdeas = \App\Models\BlogIdea::query()->where('status', 'writing')->count();
    $tabs = [
        ['admin.blog.index', 'admin.blog.tabs.posts', request()->routeIs('admin.blog.index', 'admin.blog.create', 'admin.blog.edit'), null],
        ['admin.blog.ideas.index', 'admin.blog.tabs.ideas', request()->routeIs('admin.blog.ideas.*'), $writingIdeas ?: null],
        ['admin.blog.categories.index', 'admin.blog.tabs.sections', request()->routeIs('admin.blog.categories.*'), null],
        ['admin.blog.comments.index', 'admin.blog.tabs.comments', request()->routeIs('admin.blog.comments.*'), $pendingComments ?: null],
        ['admin.blog.transfer', 'admin.blog.tabs.transfer', request()->routeIs('admin.blog.transfer'), null],
        ['admin.blog.cover-studio.index', 'admin.blog.tabs.cover_studio', request()->routeIs('admin.blog.cover-studio.*'), null],
    ];
@endphp
<nav aria-label="{{ __('admin.blog.title') }}" class="admin-tabs mb-6 flex gap-1 overflow-x-auto border-b border-gray-200">
    @foreach ($tabs as [$route, $label, $active, $badge])
        <a href="{{ route($route) }}" @class(['-mb-px inline-flex shrink-0 items-center gap-2 whitespace-nowrap rounded-t-lg border-b-2 px-3 py-2 text-sm font-medium', 'border-brand-600 bg-brand-50 text-brand-800' => $active, 'border-transparent text-gray-600 hover:bg-gray-50 hover:text-gray-900' => ! $active]) @if ($active) aria-current="page" @endif>
            {{ __($label) }}
            @if ($badge)
                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-800" data-test="pending-comments">{{ $badge }}</span>
            @endif
        </a>
    @endforeach
</nav>
