@php
    // A link to a page's wording in Localization, for staff who may edit it.
    $textLink = fn (string $prefix) => $textLocale && auth()->user()->can(\App\Enums\Permission::TranslationsEdit->value)
        ? route('admin.translations.edit', ['locale' => $textLocale, 'search' => $prefix]) : null;
    $publishButton = fn (bool $published) => $published ? 'text-gray-700 ring-1 ring-gray-300' : 'bg-primary text-on-primary';
@endphp
<x-layouts.admin :title="__('admin.pages.title')">
    <p class="text-sm text-gray-600">{{ __('admin.pages.intro') }}</p>

    @if (session('status') && Lang::has('admin.pages.status.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.pages.status.'.session('status')) }}</p>
    @endif

    <div class="mt-4 flex flex-wrap justify-end gap-2">
        <a href="{{ route('admin.pages.menu') }}" class="inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium text-brand-700 ring-1 ring-brand-200 hover:bg-brand-50" data-test="site-menu-link">@svg('lucide-menu', 'h-4 w-4', ['aria-hidden' => 'true']){{ __('admin.pages.menu.title') }}</a>
        <a href="{{ route('admin.pages.create') }}" class="rounded-md bg-primary px-3 py-1.5 text-sm font-medium text-on-primary">{{ __('admin.pages.add') }}</a>
    </div>

    {{-- Every page of the site: its wording, a custom version where it can have one, and whether visitors see it. --}}
    <h2 class="mt-6 font-semibold text-gray-900">{{ __('admin.pages.site_title') }}</h2>
    <p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('admin.pages.site_intro') }}</p>
    <div class="mt-3 overflow-x-auto rounded-lg border border-gray-200 bg-white" data-test="site-pages">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-xs font-medium uppercase text-gray-500">
                <tr>
                    <th scope="col" class="px-3 py-2 text-start">{{ __('admin.pages.fields.title') }}</th>
                    <th scope="col" class="px-3 py-2 text-start">{{ __('admin.pages.address') }}</th>
                    <th scope="col" class="px-3 py-2 text-start">{{ __('admin.pages.state') }}</th>
                    <th scope="col" class="px-3 py-2"><span class="sr-only">{{ __('admin.translations.actions') }}</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach (\App\Support\SitePages::PAGES as $key => [$routeName, $prefix, $kind, $hideable])
                    @php
                        $page = $custom->get($key);
                        $isHidden = in_array($key, $hidden, true);
                        $address = $routeName ? route($routeName) : null;
                    @endphp
                    <tr data-test="site-page-{{ $key }}" @class(['bg-gray-50/70' => $isHidden])>
                        <td class="px-3 py-2">
                            {{ __('admin.pages.site.'.$key) }}
                            @if ($kind === 'text')
                                <span class="block text-xs text-gray-500">{{ __('admin.pages.kinds.text') }}</span>
                            @elseif ($kind === null)
                                <span class="block text-xs text-gray-500">{{ __('admin.pages.kinds.fixed') }}</span>
                            @endif
                        </td>
                        <td class="px-3 py-2 font-mono text-xs" dir="ltr">
                            @if ($address)<a href="{{ $address }}" target="_blank" class="text-brand-700 underline">{{ parse_url($address, PHP_URL_PATH) ?: '/' }}</a>@else — @endif
                        </td>
                        <td class="px-3 py-2">
                            @if ($isHidden)
                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-800" data-test="state-hidden">{{ __('admin.pages.states.hidden') }}</span>
                            @endif
                            @if ($page)
                                <span @class(['rounded-full px-2 py-0.5 text-xs', 'bg-green-100 text-green-800' => $page->is_published, 'bg-gray-100 text-gray-700' => ! $page->is_published])>{{ __('admin.pages.states.custom_'.($page->is_published ? 'published' : 'draft')) }}</span>
                            @elseif (! $isHidden)
                                <span class="text-xs text-gray-600">{{ __('admin.pages.states.built_in') }}</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-3 py-2 text-end">
                            <div class="inline-flex flex-wrap items-center justify-end gap-x-3 gap-y-1">
                                @if ($link = $textLink($prefix))
                                    <a href="{{ $link }}" class="text-brand-700 underline" data-test="page-edit-text">{{ __('admin.pages.edit_text') }}</a>
                                @endif
                                @if ($kind === 'homepage')
                                    <a href="{{ route('admin.homepage.edit') }}" class="text-brand-700 underline">{{ __('admin.pages.customise') }}</a>
                                @elseif ($kind !== null && ! $page)
                                    <a href="{{ route('admin.pages.create', ['slug' => $key]) }}" class="text-brand-700 underline" data-test="page-customise">{{ __('admin.pages.customise') }}</a>
                                @elseif ($page)
                                    <form method="POST" action="{{ route('admin.pages.publish', $page) }}" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="rounded-md px-2.5 py-1 text-xs font-semibold {{ $publishButton($page->is_published) }}" data-test="page-publish">{{ __('admin.pages.'.($page->is_published ? 'unpublish' : 'publish')) }}</button>
                                    </form>
                                    <a href="{{ route('admin.pages.edit', $page) }}" class="text-brand-700 underline">{{ __('admin.pages.edit_custom') }}</a>
                                    <form method="POST" action="{{ route('admin.pages.destroy', $page) }}" class="inline" onsubmit="return confirm(@js(__('admin.pages.remove_custom_confirm')))">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red-700 underline">{{ __('admin.pages.remove_custom') }}</button>
                                    </form>
                                @endif
                                @if ($hideable)
                                    <form method="POST" action="{{ route('admin.pages.visibility', $key) }}" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="rounded-md px-2.5 py-1 text-xs font-semibold ring-1 {{ $isHidden ? 'text-brand-700 ring-brand-200 hover:bg-brand-50' : 'text-gray-700 ring-gray-300 hover:bg-gray-50' }}" data-test="page-visibility">{{ __('admin.pages.'.($isHidden ? 'show' : 'hide')) }}</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Pages made in administration, at /pages/their-address. --}}
    <h2 class="mt-8 font-semibold text-gray-900">{{ __('admin.pages.own_title') }}</h2>
    @if ($pages->isEmpty())
        <p class="mt-2 text-sm text-gray-500">{{ __('admin.pages.own_empty') }}</p>
    @else
        <div class="mt-3 overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-xs font-medium uppercase text-gray-500">
                    <tr>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.pages.fields.title') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.pages.address') }}</th>
                        <th scope="col" class="px-3 py-2 text-start">{{ __('admin.pages.state') }}</th>
                        <th scope="col" class="px-3 py-2"><span class="sr-only">{{ __('admin.translations.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($pages as $page)
                        <tr data-test="page-row">
                            <td class="px-3 py-2">{{ $page->localized('title') }}</td>
                            <td class="px-3 py-2 font-mono text-xs" dir="ltr"><a href="{{ $page->url() }}" target="_blank" class="text-brand-700 underline">{{ parse_url($page->url(), PHP_URL_PATH) }}</a></td>
                            <td class="px-3 py-2">
                                <span @class(['rounded-full px-2 py-0.5 text-xs', 'bg-green-100 text-green-800' => $page->is_published, 'bg-gray-100 text-gray-700' => ! $page->is_published])>{{ __('admin.pages.states.'.($page->is_published ? 'published' : 'draft')) }}</span>
                            </td>
                            <td class="whitespace-nowrap px-3 py-2 text-end">
                                <form method="POST" action="{{ route('admin.pages.publish', $page) }}" class="inline">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="me-3 rounded-md px-2.5 py-1 text-xs font-semibold {{ $publishButton($page->is_published) }}" data-test="page-publish">{{ __('admin.pages.'.($page->is_published ? 'unpublish' : 'publish')) }}</button>
                                </form>
                                <a href="{{ route('admin.pages.edit', $page) }}" class="text-brand-700 underline">{{ __('admin.common.edit') }}</a>
                                <form method="POST" action="{{ route('admin.pages.destroy', $page) }}" class="ms-3 inline" onsubmit="return confirm(@js(__('admin.pages.delete_confirm')))">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-700 underline">{{ __('admin.common.delete') }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.admin>
