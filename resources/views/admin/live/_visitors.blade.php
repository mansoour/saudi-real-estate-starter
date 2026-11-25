{{-- The live list (also returned alone for the auto-refresh). --}}
@php($number = fn (int $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale()))
<div data-live-list>
    <dl class="grid grid-cols-2 gap-3 sm:grid-cols-5" data-test="live-counts">
        @foreach (['online' => 'radio', 'members' => 'user-check', 'guests' => 'user', 'mobile' => 'smartphone', 'today' => 'calendar'] as $count => $icon)
            <div class="rounded-lg border border-gray-200 bg-white p-3">
                <dt class="flex items-center gap-1.5 text-xs text-gray-500">@svg('lucide-'.$icon, 'h-3.5 w-3.5', ['aria-hidden' => 'true']) {{ __("admin.live.counts.{$count}") }}</dt>
                <dd class="mt-1 text-2xl font-semibold tabular-nums">{{ $number($counts[$count]) }}</dd>
            </div>
        @endforeach
    </dl>

    <div class="mt-6 grid gap-6 lg:grid-cols-[1fr_18rem]">
        <section class="overflow-hidden rounded-lg border border-gray-200 bg-white" aria-labelledby="live-visitors-title">
            <h2 id="live-visitors-title" class="border-b border-gray-100 px-4 py-2 text-sm font-semibold">{{ __('admin.live.visitors') }}</h2>
            @if ($visitors->isEmpty())
                <p class="px-4 py-6 text-sm text-gray-500">{{ __('admin.live.nobody') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-100 text-sm">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                            <tr>
                                <th scope="col" class="px-3 py-2 text-start">{{ __('admin.live.who') }}</th>
                                <th scope="col" class="px-3 py-2 text-start">{{ __('admin.live.country') }}</th>
                                <th scope="col" class="px-3 py-2 text-start">{{ __('admin.live.came_from') }}</th>
                                <th scope="col" class="px-3 py-2 text-start">{{ __('admin.live.page') }}</th>
                                <th scope="col" class="px-3 py-2 text-start">{{ __('admin.live.device') }}</th>
                                <th scope="col" class="px-3 py-2 text-start">{{ __('admin.live.on_site') }}</th>
                                <th scope="col" class="px-3 py-2 text-start">{{ __('admin.live.last_seen') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($visitors as $visitor)
                                <tr data-test="live-visitor">
                                    <td class="px-3 py-2">
                                        @if ($visitor->user)
                                            <a href="{{ route('admin.members.show', $visitor->user) }}" class="inline-flex items-center gap-2 font-medium text-brand-700 hover:underline">
                                                <x-avatar :user="$visitor->user" size="h-6 w-6" text="text-[10px]" />
                                                {{ $visitor->user->name }}
                                            </a>
                                            @if ($visitor->user->roles->isNotEmpty())
                                                <span class="ms-1 rounded-full bg-gray-100 px-1.5 py-0.5 text-[10px] text-gray-600">{{ __('admin.live.staff') }}</span>
                                            @endif
                                        @else
                                            <span class="inline-flex items-center gap-2 text-gray-600">@svg('lucide-user', 'h-4 w-4', ['aria-hidden' => 'true']) {{ __('admin.live.guest') }}</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-2" data-test="live-country">
                                        @if ($visitor->visit?->country)
                                            {{-- The flag alone saves room; the country's name on hover and for screen readers. --}}
                                            <span class="country-code cursor-default" title="{{ \App\Support\Countries::name($visitor->visit->country) }}" role="img" aria-label="{{ \App\Support\Countries::name($visitor->visit->country) }}">{{ strtoupper((string) $visitor->visit->country) }}</span>
                                        @else
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-2 text-xs" data-test="live-source">
                                        @if ($visitor->visit)
                                            <span class="rounded-full bg-gray-100 px-2 py-0.5">{{ __('admin.visits.sources.'.$visitor->visit->source) }}</span>
                                            @if ($visitor->visit->referrer_host)<a href="{{ $visitor->visit->referrer ?: 'https://'.$visitor->visit->referrer_host }}" target="_blank" rel="noopener noreferrer" class="ms-1 font-mono text-brand-700 hover:underline" dir="ltr">{{ $visitor->visit->referrer_host }}</a>@endif
                                        @else
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </td>
                                    <td class="max-w-[14rem] px-3 py-2" data-test="live-page"><x-admin.page-link :path="$visitor->path" /></td>
                                    <td class="px-3 py-2">@svg('lucide-'.($visitor->device === 'mobile' ? 'smartphone' : 'monitor'), 'h-4 w-4 text-gray-500', ['aria-label' => __('admin.live.devices.'.$visitor->device)]) <span class="text-xs uppercase text-gray-400">{{ $visitor->locale }}</span></td>
                                    <td class="whitespace-nowrap px-3 py-2 text-gray-600">{{ $visitor->started_at->locale(app()->getLocale())->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE) }}</td>
                                    <td class="whitespace-nowrap px-3 py-2 text-gray-600">{{ $visitor->last_seen_at->locale(app()->getLocale())->diffForHumans() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <div class="space-y-6">
            <section class="rounded-lg border border-gray-200 bg-white p-4" aria-labelledby="live-pages-title">
                <h2 id="live-pages-title" class="text-sm font-semibold">{{ __('admin.live.top_pages') }}</h2>
                <ul class="mt-2 space-y-1 text-sm">
                    @forelse ($pages as $path => $total)
                        <li class="flex justify-between gap-2"><x-admin.page-link :path="$path" /><span class="shrink-0 tabular-nums text-gray-600">{{ $number($total) }}</span></li>
                    @empty
                        <li class="text-gray-500">—</li>
                    @endforelse
                </ul>
            </section>
            <section class="rounded-lg border border-gray-200 bg-white p-4" aria-labelledby="live-activity-title">
                <h2 id="live-activity-title" class="text-sm font-semibold">{{ __('admin.live.activity') }}</h2>
                <ul class="mt-2 space-y-2 text-sm">
                    @forelse ($activity as $event)
                        <li><span class="text-gray-800">{{ __('ui.live.'.$event['type'], ['name' => $event['name']]) }}</span> <span class="block text-xs text-gray-500">{{ $event['ago'] }}</span></li>
                    @empty
                        <li class="text-gray-500">{{ __('admin.live.no_activity') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
</div>
