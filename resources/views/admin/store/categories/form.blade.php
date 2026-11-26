<x-layouts.admin :title="$category->exists ? $category->localized('name') : __('store.admin.categories.create')">
    <x-admin.section-tabs section="catalog" />
    <a href="{{ route('admin.store.categories.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>

    <form method="POST" action="{{ $category->exists ? route('admin.store.categories.update', $category) : route('admin.store.categories.store') }}" enctype="multipart/form-data" class="mt-4 max-w-2xl space-y-4 rounded-2xl border border-gray-200 bg-white p-5" data-test="category-form">
        @csrf
        @if ($category->exists) @method('PUT') @endif
        <x-admin.localized-field name="name" :label="__('store.admin.categories.name')" :value="$category->name ?? []" required />
        <x-admin.localized-field name="description" :label="__('store.admin.categories.description')" :value="$category->description ?? []" textarea :rows="2" />
        <div><x-input-label for="slug" :value="__('store.admin.products.fields.slug')" /><x-text-input id="slug" name="slug" :value="old('slug', $category->slug)" maxlength="120" dir="ltr" class="mt-1 block w-full" /><x-input-error :messages="$errors->get('slug')" class="mt-1" /></div>
        <div>
            <x-input-label for="parent_id" :value="__('store.admin.categories.parent')" />
            <select id="parent_id" name="parent_id" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">
                <option value="">{{ __('store.admin.categories.top_level') }}</option>
                @foreach ($parents as $parent)<option value="{{ $parent->id }}" @selected((int) old('parent_id', $category->parent_id) === $parent->id)>{{ $parent->localized('name') }}</option>@endforeach
            </select>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><x-input-label for="sort_order" :value="__('store.admin.products.fields.sort_order')" /><x-text-input id="sort_order" name="sort_order" type="number" min="0" :value="old('sort_order', $category->sort_order ?? 0)" class="mt-1 block w-full" /></div>
            <div>
                <x-input-label for="image" :value="__('store.admin.categories.image')" />
                <input id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp" class="mt-1 block text-sm">
                @if ($category->image_path)<label class="mt-1 flex items-center gap-2 text-xs"><input type="checkbox" name="remove_image" value="1" class="rounded border-gray-300"> {{ __('store.admin.categories.remove_image') }}</label>@endif
            </div>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $category->is_active)) class="rounded border-gray-300"> {{ __('store.admin.common.shown') }}</label>
        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
    </form>
    @if ($category->exists)
        <form method="POST" action="{{ route('admin.store.categories.destroy', $category) }}" class="mt-4" onsubmit="return confirm(@js(__('store.admin.categories.delete_confirm')))">@csrf @method('DELETE')<button type="submit" class="text-sm font-medium text-red-700 underline">{{ __('store.admin.common.delete') }}</button></form>
    @endif
</x-layouts.admin>
