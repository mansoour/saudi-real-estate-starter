@php
    // A custom version of one of the site's own pages keeps that page's address.
    $siteKind = \App\Support\SitePages::PAGES[old('slug', $page->slug)][2] ?? null;
@endphp
<x-layouts.admin :title="$page->exists ? __('admin.pages.edit_title', ['title' => $page->localized('title')]) : __('admin.pages.add')">
    <a href="{{ route('admin.pages.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>

    @if (in_array($siteKind, ['replace', 'text'], true))
        <p class="mt-4 rounded-md bg-brand-50 px-3 py-2 text-sm text-brand-900" data-test="custom-version-note">
            {{ __('admin.pages.custom_note.'.$siteKind, ['page' => __('admin.pages.site.'.old('slug', $page->slug))]) }}
        </p>
    @endif

    <form method="POST" action="{{ $page->exists ? route('admin.pages.update', $page) : route('admin.pages.store') }}" class="mt-4 space-y-6">
        @csrf
        @if ($page->exists)
            @method('PUT')
        @endif

        <div class="grid gap-4 rounded-lg border border-gray-200 bg-white p-4 sm:grid-cols-3">
            <div>
                <x-input-label for="slug" :value="__('admin.pages.fields.slug')" />
                <x-text-input id="slug" name="slug" :value="old('slug', $page->slug)" dir="ltr" required class="mt-1 block w-full" :readonly="$siteKind !== null" />
                <p class="mt-1 text-xs text-gray-500">{{ __('admin.pages.slug_hint') }}</p>
                <x-input-error :messages="$errors->get('slug')" class="mt-1" />
            </div>
            <div>
                <x-input-label for="footer_group" :value="__('admin.pages.fields.footer_group')" />
                <select id="footer_group" name="footer_group" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                    <option value="">{{ __('admin.pages.footer.none') }}</option>
                    @foreach (\App\Models\Page::FOOTER_GROUPS as $group)
                        <option value="{{ $group }}" @selected(old('footer_group', $page->footer_group) === $group)>{{ __("admin.pages.footer.{$group}") }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-end gap-4">
                <div>
                    <x-input-label for="sort_order" :value="__('admin.plans.fields.sort_order')" />
                    <x-text-input id="sort_order" name="sort_order" type="number" min="0" :value="old('sort_order', $page->sort_order ?? 0)" class="mt-1 block w-20" />
                </div>
                <label class="flex items-center gap-2 pb-2 text-sm">
                    <input type="hidden" name="is_published" value="0">
                    <input type="checkbox" name="is_published" value="1" @checked(old('is_published', $page->is_published)) class="rounded border-gray-300">
                    {{ __('admin.pages.fields.is_published') }}
                </label>
            </div>
        </div>

        <div class="grid gap-6 rounded-lg border border-gray-200 bg-white p-4 lg:grid-cols-2">
            <x-admin.localized-field name="title" :label="__('admin.pages.fields.title')" :value="$page->title ?? []" required />
            <x-admin.localized-field name="summary" :label="__('admin.pages.fields.summary')" :value="$page->summary ?? []" />
            <div class="lg:col-span-2">
                <x-admin.localized-field name="body" :label="__('admin.pages.fields.body')" :value="$page->body ?? []" textarea :rows="16" :required="$siteKind !== 'text'" :hint="__('admin.pages.body_hint')" />
            </div>
        </div>

        <x-primary-button>{{ __('admin.common.save') }}</x-primary-button>
    </form>
</x-layouts.admin>
