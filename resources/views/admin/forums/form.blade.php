<x-layouts.admin :title="$category->exists ? __('admin.forums.edit_title', ['name' => $category->localized('title')]) : __('admin.forums.create_title')">
    <a href="{{ route('admin.forums.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>

    <form method="POST" action="{{ $category->exists ? route('admin.forums.update', $category) : route('admin.forums.store') }}" enctype="multipart/form-data"
          class="mt-4 grid gap-6 lg:grid-cols-2" x-data="{ view: @js(old('view_access', $category->view_access)), post: @js(old('post_access', $category->post_access)), prefix: @js(old('prefix_type', $category->prefix_type ?? '')) }">
        @csrf
        @if ($category->exists) @method('PUT') @endif

        <section class="space-y-4 rounded-lg border border-gray-200 bg-white p-5">
            <x-admin.localized-field name="title" :label="__('admin.forums.fields.title')" :value="old('title', $category->title ?? [])" required />
            <x-admin.localized-field name="description" :label="__('admin.forums.fields.description')" :value="old('description', $category->description ?? [])" textarea :rows="2" />

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <x-input-label for="slug" :value="__('admin.forums.fields.slug')" />
                    <x-text-input id="slug" name="slug" :value="old('slug', $category->slug)" required dir="ltr" pattern="[a-z0-9-]+" class="mt-1 block w-full" />
                    <p class="mt-1 text-xs text-gray-500">{{ __('admin.forums.fields.slug_hint') }}</p>
                    <x-input-error :messages="$errors->get('slug')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="parent_id" :value="__('admin.forums.fields.parent')" />
                    <select id="parent_id" name="parent_id" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500">
                        <option value="">{{ __('admin.forums.fields.no_parent') }}</option>
                        @foreach ($parents as $parent)
                            <option value="{{ $parent->id }}" @selected((int) old('parent_id', $category->parent_id) === $parent->id)>{{ $parent->localized('title') }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('parent_id')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="icon" :value="__('admin.forums.fields.icon')" />
                    <x-text-input id="icon" name="icon" :value="old('icon', $category->icon)" dir="ltr" placeholder="messages-square" class="mt-1 block w-full" />
                    <p class="mt-1 text-xs text-gray-500">{{ __('admin.forums.fields.icon_hint') }}</p>
                    <x-input-error :messages="$errors->get('icon')" class="mt-1" />
                </div>
                <div>
                    <x-input-label for="sort_order" :value="__('admin.forums.fields.sort_order')" />
                    <x-text-input id="sort_order" name="sort_order" type="number" min="0" max="1000" :value="old('sort_order', $category->sort_order ?? 0)" class="mt-1 block w-full" />
                </div>
            </div>

            <div>
                <x-input-label for="image" :value="__('admin.forums.fields.image')" />
                @if ($category->imageUrl())
                    <div class="mt-1 flex items-center gap-3">
                        <img src="{{ $category->imageUrl() }}" alt="" class="h-12 w-12 rounded-lg object-cover">
                        <label class="flex items-center gap-1 text-xs text-red-700"><input type="checkbox" name="remove_image" value="1" class="rounded border-gray-300"> {{ __('admin.forums.fields.remove_image') }}</label>
                    </div>
                @endif
                <input id="image" name="image" type="file" accept="image/png,image/jpeg,image/webp" class="mt-2 block text-sm">
                <p class="mt-1 text-xs text-gray-500">{{ __('admin.forums.fields.image_hint') }}</p>
                <x-input-error :messages="$errors->get('image')" class="mt-1" />
            </div>
        </section>

        <section class="space-y-5 self-start rounded-lg border border-gray-200 bg-white p-5">
            <fieldset>
                <legend class="text-sm font-medium text-gray-900">{{ __('admin.forums.fields.who_views') }}</legend>
                <div class="mt-2 space-y-1">
                    @foreach (\App\Models\ForumCategory::VIEW_ACCESS as $option)
                        <label class="flex items-center gap-2 text-sm"><input type="radio" name="view_access" value="{{ $option }}" x-model="view" class="border-gray-300 text-brand-600"> {{ __("admin.forums.view_access.{$option}") }}</label>
                    @endforeach
                </div>
                <div x-show="view === 'roles'" class="mt-2 flex flex-wrap gap-3 rounded-md bg-gray-50 p-3">
                    @foreach ($roles as $role)
                        <label class="flex items-center gap-1 text-sm"><input type="checkbox" name="view_roles[]" value="{{ $role }}" @checked(in_array($role, old('view_roles', $category->view_roles ?? []), true)) class="rounded border-gray-300"> {{ \App\Support\RoleLabel::of($role) }}</label>
                    @endforeach
                </div>
                <x-input-error :messages="array_merge($errors->get('view_access'), $errors->get('view_roles'))" class="mt-1" />
            </fieldset>

            <fieldset>
                <legend class="text-sm font-medium text-gray-900">{{ __('admin.forums.fields.who_posts') }}</legend>
                <div class="mt-2 space-y-1">
                    @foreach (\App\Models\ForumCategory::POST_ACCESS as $option)
                        <label class="flex items-center gap-2 text-sm"><input type="radio" name="post_access" value="{{ $option }}" x-model="post" class="border-gray-300 text-brand-600"> {{ __("admin.forums.post_access.{$option}") }}</label>
                    @endforeach
                </div>
                <div x-show="post === 'roles'" class="mt-2 flex flex-wrap gap-3 rounded-md bg-gray-50 p-3">
                    @foreach ($roles as $role)
                        <label class="flex items-center gap-1 text-sm"><input type="checkbox" name="post_roles[]" value="{{ $role }}" @checked(in_array($role, old('post_roles', $category->post_roles ?? []), true)) class="rounded border-gray-300"> {{ \App\Support\RoleLabel::of($role) }}</label>
                    @endforeach
                </div>
                <x-input-error :messages="array_merge($errors->get('post_access'), $errors->get('post_roles'))" class="mt-1" />
                <p class="mt-2 text-xs text-gray-500">{{ __('admin.forums.fields.access_hint') }}</p>
            </fieldset>

            {{-- A prefix before each new thread's title: a country (shown as its code) or one of this category's labels. --}}
            <fieldset data-test="category-prefixes">
                <legend class="text-sm font-medium text-gray-900">{{ __('admin.forums.prefixes.title') }}</legend>
                <div class="mt-2 space-y-1">
                    @foreach (['' => 'none', 'country' => 'country', 'list' => 'list'] as $value => $label)
                        <label class="flex items-center gap-2 text-sm"><input type="radio" name="prefix_type" value="{{ $value }}" x-model="prefix" class="border-gray-300 text-brand-600"> {{ __("admin.forums.prefixes.types.{$label}") }}</label>
                    @endforeach
                </div>
                <div x-show="prefix === 'list'" class="mt-2">
                    <x-input-label for="prefix_list" :value="__('admin.forums.prefixes.list')" />
                    <textarea id="prefix_list" name="prefix_list" rows="5" dir="auto" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm" placeholder="Question | سؤال">{{ old('prefix_list', collect($category->prefixes ?? [])->map(fn ($p) => trim(($p['en'] ?? '').' | '.($p['ar'] ?? ''), ' |'))->implode("\n")) }}</textarea>
                    <p class="mt-1 text-xs text-gray-500">{{ __('admin.forums.prefixes.list_hint') }}</p>
                    <x-input-error :messages="$errors->get('prefix_list')" class="mt-1" />
                </div>
                <label x-show="prefix !== ''" class="mt-2 flex items-center gap-2 text-sm">
                    <input type="hidden" name="prefix_required" value="0">
                    <input type="checkbox" name="prefix_required" value="1" @checked(old('prefix_required', $category->prefix_required)) class="rounded border-gray-300"> {{ __('admin.forums.prefixes.required') }}
                </label>
            </fieldset>

            <label class="flex items-start gap-2 text-sm">
                <input type="hidden" name="is_locked" value="0">
                <input type="checkbox" name="is_locked" value="1" @checked(old('is_locked', $category->is_locked)) class="mt-0.5 rounded border-gray-300">
                <span><span class="font-medium text-gray-800">{{ __('admin.forums.fields.locked') }}</span><span class="block text-xs text-gray-500">{{ __('admin.forums.fields.locked_hint') }}</span></span>
            </label>
        </section>

        <div class="lg:col-span-2"><x-primary-button>{{ __('ui.actions.save') }}</x-primary-button></div>
    </form>
</x-layouts.admin>
