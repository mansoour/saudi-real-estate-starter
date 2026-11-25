<x-layouts.admin :title="$category->exists ? __('admin.blog.sections.edit_title') : __('admin.blog.sections.new')">
    @include('admin.blog._tabs')
    <a href="{{ route('admin.blog.categories.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>

    <form method="POST" action="{{ $category->exists ? route('admin.blog.categories.update', $category) : route('admin.blog.categories.store') }}" class="mt-4 space-y-6">
        @csrf
        @if ($category->exists)
            @method('PUT')
        @endif

        <div class="grid gap-4 rounded-lg border border-gray-200 bg-white p-4 sm:grid-cols-3">
            <div>
                <x-input-label for="slug" :value="__('admin.blog.sections.slug')" />
                <x-text-input id="slug" name="slug" :value="old('slug', $category->slug)" dir="ltr" required maxlength="60" class="mt-1 block w-full" />
                <p class="mt-1 text-xs text-gray-500">{{ __('admin.blog.sections.slug_hint') }}</p>
                <x-input-error :messages="$errors->get('slug')" class="mt-1" />
            </div>
            <div>
                <x-input-label for="sort_order" :value="__('admin.plans.fields.sort_order')" />
                <x-text-input id="sort_order" name="sort_order" type="number" min="0" max="999" :value="old('sort_order', $category->sort_order ?? 0)" class="mt-1 block w-24" />
            </div>
            <label class="flex items-center gap-2 self-end pb-2 text-sm">
                <input type="hidden" name="is_visible" value="0">
                <input type="checkbox" name="is_visible" value="1" @checked(old('is_visible', $category->is_visible)) class="rounded border-gray-300">
                {{ __('admin.blog.sections.is_visible') }}
            </label>
        </div>

        <div class="grid gap-6 rounded-lg border border-gray-200 bg-white p-4 lg:grid-cols-2">
            <x-admin.localized-field name="name" :label="__('admin.blog.sections.name')" :value="$category->name ?? []" required />
            <x-admin.localized-field name="description" :label="__('admin.blog.sections.description')" :value="$category->description ?? []" textarea :rows="3" :hint="__('admin.blog.sections.description_hint')" />
        </div>

        <x-primary-button>{{ __('admin.common.save') }}</x-primary-button>
    </form>
</x-layouts.admin>
