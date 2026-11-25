<x-layouts.admin :title="__('admin.extension_admin.title')">
    <x-admin.section-tabs section="extension" />
    @php($number = fn (int $value) => \Illuminate\Support\Number::format($value, locale: app()->getLocale()))

    @php($date = fn ($value) => $value?->timezone(config('saas.business_timezone'))->translatedFormat('j M Y, H:i'))

    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="text-sm text-gray-600">{{ __('admin.extension_admin.intro') }}</p>
    </div>

    @if (session('status') === 'disconnected')
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.activity.extension.disconnected') }}</p>
    @endif

    <x-admin.stats class="mt-6" data-test="extension-counts" :items="collect(['connected' => 'plug', 'members' => 'users', 'active_week' => 'activity'])->map(fn ($icon, $key) => ['label' => __('admin.extension_admin.counts.'.$key), 'value' => $counts[$key], 'icon' => $icon])->values()->all()" />

    <div class="mt-6 grid gap-4 lg:grid-cols-2">
        {{-- Release: the version members should have, and where they get it. --}}
        <section class="rounded-lg border border-gray-200 bg-white p-4" data-test="extension-release">
            <h2 class="font-semibold text-gray-900">{{ __('admin.extension_admin.release') }}</h2>
            <dl class="mt-3 space-y-2 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('admin.extension_admin.latest') }}</dt><dd class="font-medium" dir="ltr">{{ $latest ?? '—' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('admin.extension_admin.minimum') }}</dt><dd class="font-medium" dir="ltr" data-test="extension-minimum">{{ $minimum ?? '—' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('admin.extension_admin.store') }}</dt><dd class="truncate">@if ($storeUrl)<a href="{{ $storeUrl }}" target="_blank" rel="noopener noreferrer" class="text-brand-700 underline" dir="ltr">{{ $storeUrl }}</a>@else — @endif</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('admin.extension_admin.alerts') }}</dt><dd class="font-medium">{{ $alerts ? __('admin.extension_admin.on') : __('admin.extension_admin.off') }}</dd></div>
            </dl>
            <div class="mt-4 flex flex-wrap gap-2 text-sm">
                @can(\App\Enums\Permission::SettingsManage->value)
                    <a href="{{ route('admin.extension.settings') }}" class="rounded-md bg-brand-600 px-3 py-1.5 font-medium text-on-primary hover:bg-brand-700">{{ __('admin.extension_admin.edit_settings') }}</a>
                @endcan
                @can(\App\Enums\Permission::AnnouncementsSend->value)
                    <a href="{{ route('admin.announcements.create', ['audience' => 'extension']) }}" class="rounded-md border border-gray-300 px-3 py-1.5 font-medium text-gray-700 hover:bg-gray-50" data-test="extension-send-alert">{{ __('admin.extension_admin.send_alert') }}</a>
                @endcan
            </div>
        </section>

        {{-- Versions in use. --}}
        <section class="rounded-lg border border-gray-200 bg-white p-4" data-test="extension-versions">
            <h2 class="font-semibold text-gray-900">{{ __('admin.extension_admin.versions') }}</h2>
            @if ($versions === [])
                <p class="mt-3 text-sm text-gray-500">{{ __('admin.extension_admin.no_versions') }}</p>
            @else
                <ul class="mt-3 space-y-2 text-sm">
                    @foreach ($versions as $row)
                        <li class="flex items-center justify-between gap-3">
                            <span dir="ltr" class="font-medium">{{ $row['version'] ?? '—' }}</span>
                            <span class="flex items-center gap-2">
                                @if ($minimum && (! $row['version'] || version_compare($row['version'], $minimum, '<')))
                                    <span class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-800">{{ __('admin.extension_admin.blocked') }}</span>
                                @elseif ($latest && $row['version'] && version_compare($row['version'], $latest, '<'))
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800">{{ __('admin.extension_admin.outdated') }}</span>
                                @endif
                                <span class="tabular-nums text-gray-600">{{ $number($row['total']) }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    {{-- Every linked browser, newest first: who, which version, when, and disconnecting one. --}}
    <section id="extension-linked" class="mt-8" data-test="extension-linked">
        <h2 class="font-semibold text-gray-900">{{ __('admin.extension_admin.linked') }}</h2>
        <form method="GET" action="{{ route('admin.extension.index') }}#extension-linked" class="mt-3 flex flex-wrap items-end gap-2" role="search">
            <label for="extension-search" class="sr-only">{{ __('admin.activity.search') }}</label>
            <input id="extension-search" name="search" type="search" value="{{ $search }}" placeholder="{{ __('admin.activity.search_extension') }}"
                   class="w-64 rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">
            <x-secondary-button type="submit">{{ __('admin.activity.search') }}</x-secondary-button>
        </form>
        @include('admin.partials.empty', ['empty' => $linked->isEmpty()])
        @if ($linked->isNotEmpty())
            <div class="mt-4 overflow-x-auto rounded-lg border border-gray-200 bg-white">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                        <tr>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('admin.activity.member') }}</th>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('admin.activity.extension.version') }}</th>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('admin.activity.extension.connected') }}</th>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('admin.activity.extension.last_used') }}</th>
                            <th scope="col" class="px-3 py-2 text-start">{{ __('admin.activity.extension.expires') }}</th>
                            <th scope="col" class="px-3 py-2"><span class="sr-only">{{ __('admin.activity.extension.disconnect') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($linked as $token)
                            @php($pairing = $pairings[$token->id] ?? null)
                            @php($expired = $token->expires_at?->isPast() ?? false)
                            <tr data-test="extension-row">
                                <td class="px-3 py-2">@include('admin.partials.member', ['user' => $users[$token->tokenable_id] ?? null])</td>
                                <td class="px-3 py-2 text-gray-600" dir="ltr">{{ $pairing?->extension_version ?? '—' }} <span class="text-xs text-gray-400">{{ $pairing?->platform }}</span></td>
                                <td class="whitespace-nowrap px-3 py-2 text-gray-600">{{ $date($token->created_at) }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-gray-600">{{ $token->last_used_at ? $token->last_used_at->locale(app()->getLocale())->diffForHumans() : __('admin.activity.extension.never') }}</td>
                                <td class="whitespace-nowrap px-3 py-2 {{ $expired ? 'text-red-700' : 'text-gray-600' }}">{{ $expired ? __('admin.activity.extension.expired') : $date($token->expires_at) }}</td>
                                <td class="px-3 py-2 text-end">
                                    @can(\App\Enums\Permission::UsersManage->value)
                                        <form method="POST" action="{{ route('admin.extension.disconnect', $token->id) }}" onsubmit="return confirm(@js(__('admin.activity.extension.disconnect_confirm')))">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-xs text-red-700 underline">{{ __('admin.activity.extension.disconnect') }}</button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $linked->links() }}</div>
        @endif
    </section>
</x-layouts.admin>
