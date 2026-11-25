<x-layouts.admin :title="__('admin.newsletter.title')">
    <x-admin.section-tabs section="marketing" />
    <p class="text-sm text-gray-600">{{ __('admin.newsletter.intro') }}</p>

    <x-admin.stats class="mt-4" data-test="newsletter-counts" :items="collect(['active' => 'mail-check', 'members' => 'users', 'visitors' => 'user-round', 'last_30_days' => 'trending-up', 'pending' => 'hourglass', 'unsubscribed' => 'mail-x'])->map(fn ($icon, $key) => ['label' => __('admin.newsletter.counts.'.$key), 'value' => $counts[$key], 'icon' => $icon])->values()->all()" />

    <form method="GET" class="mt-5 flex flex-wrap items-end gap-3">
        <div>
            <label for="nl-kind" class="block text-xs font-medium text-gray-600">{{ __('admin.newsletter.kind') }}</label>
            <select id="nl-kind" name="kind" class="mt-1 rounded-md border-gray-300 text-sm">
                <option value="">{{ __('admin.newsletter.all') }}</option>
                @foreach (['members', 'visitors'] as $kind)
                    <option value="{{ $kind }}" @selected(($filters['kind'] ?? null) === $kind)>{{ __("admin.newsletter.kinds.{$kind}") }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="nl-status" class="block text-xs font-medium text-gray-600">{{ __('admin.newsletter.status') }}</label>
            <select id="nl-status" name="status" class="mt-1 rounded-md border-gray-300 text-sm">
                <option value="">{{ __('admin.newsletter.all') }}</option>
                @foreach (['active', 'pending', 'unsubscribed'] as $status)
                    <option value="{{ $status }}" @selected(($filters['status'] ?? null) === $status)>{{ __("admin.newsletter.statuses.{$status}") }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="nl-q" class="block text-xs font-medium text-gray-600">{{ __('admin.newsletter.search') }}</label>
            <input id="nl-q" name="q" value="{{ $filters['q'] ?? '' }}" dir="ltr" class="mt-1 rounded-md border-gray-300 text-sm">
        </div>
        <button type="submit" class="rounded-md bg-brand-600 px-3 py-2 text-sm font-medium text-on-primary hover:bg-brand-700">{{ __('admin.newsletter.filter') }}</button>
        <a href="{{ route('admin.newsletter.export', request()->query()) }}" class="ms-auto inline-flex items-center gap-1.5 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50" data-test="newsletter-export">
            @svg('lucide-download', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('admin.newsletter.export') }}
        </a>
    </form>

    @if ($subscribers->isEmpty())
        <p class="mt-6 rounded-lg border border-dashed border-gray-300 bg-white p-6 text-center text-sm text-gray-600">{{ __('admin.newsletter.empty') }}</p>
    @else
        <div class="mt-4 overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-xs font-medium uppercase text-gray-500">
                    <tr>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.newsletter.email') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.newsletter.kind') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.newsletter.status') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.newsletter.source') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.newsletter.since') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($subscribers as $subscriber)
                        <tr data-test="newsletter-row">
                            <td class="px-3 py-2">
                                <span class="block font-medium text-gray-900" dir="ltr">{{ $subscriber->email }}</span>
                                @if ($subscriber->user)
                                    <a href="{{ route('admin.members.show', $subscriber->user) }}" class="text-xs text-brand-700 hover:underline">{{ $subscriber->user->name }}</a>
                                @endif
                            </td>
                            <td class="px-3 py-2 text-gray-700">{{ __('admin.newsletter.kinds.'.($subscriber->user_id ? 'members' : 'visitors')) }}</td>
                            <td class="px-3 py-2">
                                <span @class(['rounded-full px-2 py-0.5 text-xs font-medium', 'bg-green-100 text-green-800' => $subscriber->status() === 'active', 'bg-amber-100 text-amber-800' => $subscriber->status() === 'pending', 'bg-gray-100 text-gray-600' => $subscriber->status() === 'unsubscribed'])>{{ __('admin.newsletter.statuses.'.$subscriber->status()) }}</span>
                            </td>
                            <td class="px-3 py-2 text-gray-700">{{ __('admin.newsletter.sources.'.$subscriber->source) }}</td>
                            <td class="px-3 py-2 text-gray-700">{{ ($subscriber->unsubscribed_at ?? $subscriber->confirmed_at ?? $subscriber->created_at)?->timezone(config('saas.business_timezone'))->format('Y-m-d') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $subscribers->links() }}</div>
    @endif
</x-layouts.admin>
