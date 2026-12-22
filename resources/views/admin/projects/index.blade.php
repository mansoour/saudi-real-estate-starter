<x-layouts.admin :title="__('projects.admin.title')">
    @php($number = fn ($value) => \Illuminate\Support\Number::format((float) $value, locale: app()->getLocale()))
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="max-w-3xl text-sm text-gray-600">{{ __('projects.admin.intro') }}</p>
        <a href="{{ route('admin.projects.create') }}" class="inline-flex items-center gap-2 rounded-md bg-brand-800 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-900" data-test="project-new">@svg('lucide-plus', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('projects.admin.new') }}</a>
    </div>
    @if (session('status') && Lang::has('projects.admin.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('projects.admin.'.session('status')) }}</p>
    @endif

    @if ($projects->isEmpty())
        <p class="mt-6 rounded-lg border border-dashed border-gray-300 bg-white px-6 py-10 text-center text-sm text-gray-500">{{ __('projects.admin.empty') }}</p>
    @else
        <ul class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3" data-test="admin-projects">
            @foreach ($projects as $project)
                @php($counts = $project->counts())
                <li class="rounded-2xl border border-gray-200 bg-white p-5">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xs font-semibold text-brand-700">{{ __('projects.kinds.'.$project->kind) }}</p>
                            <a href="{{ route('admin.projects.edit', $project) }}" class="mt-1 block truncate font-semibold text-gray-900 hover:text-brand-700">{{ $project->localized('title') }}</a>
                            <p class="mt-0.5 truncate text-xs text-gray-500">{{ $project->locationLabel() ?: '—' }}</p>
                        </div>
                        <span @class(['shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold', 'bg-emerald-100 text-emerald-900' => $project->isPublic(), 'bg-gray-100 text-gray-700' => ! $project->isPublic()])>{{ __('projects.admin.statuses.'.$project->status) }}</span>
                    </div>
                    <p class="mt-4 text-sm text-gray-600">{{ __('projects.admin.counts', ['available' => $number($counts['available']), 'reserved' => $number($counts['reserved']), 'sold' => $number($counts['sold'])]) }}</p>
                    <div class="mt-4 flex flex-wrap gap-2 text-sm">
                        <a href="{{ route('admin.projects.edit', $project) }}" class="rounded-md bg-brand-800 px-3 py-1.5 font-semibold text-white hover:bg-brand-900">{{ __('projects.admin.edit') }}</a>
                        @if ($project->isPublic())<a href="{{ $project->url() }}" target="_blank" rel="noopener" class="rounded-md px-3 py-1.5 font-semibold text-brand-800 ring-1 ring-gray-300 hover:bg-gray-50">{{ __('projects.admin.view') }}</a>@endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.admin>
