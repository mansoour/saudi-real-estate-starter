<x-layouts.public :title="__('community.new_thread').' · '.__('community.title')">
    <x-community.header :title="__('community.new_thread')" :intro="__('community.create.intro')" />

    <div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8">
        @php
            // Each category's prefix choices, so the form shows the right picker for the chosen category.
            $prefixes = $categories->mapWithKeys(fn ($category) => [$category->slug => ['type' => $category->prefix_type, 'required' => (bool) $category->prefix_required, 'choices' => $category->prefix_type === 'list' ? $category->prefixChoices() : []]]);
        @endphp
        <form method="POST" action="{{ route('community.threads.store') }}" enctype="multipart/form-data" class="member-card space-y-5 p-5 sm:p-6" data-test="new-thread-form"
              x-data="{ category: @js(old('category', $selected ?: $categories->first()?->slug)), prefixes: @js($prefixes), get prefix() { return this.prefixes[this.category] ?? { type: null, required: false, choices: {} }; } }">
            @csrf
            <div>
                <x-input-label for="category" :value="__('community.create.category')" />
                <select id="category" name="category" x-model="category" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500">
                    @foreach ($categories as $category)
                        <option value="{{ $category->slug }}" @selected(old('category', $selected) === $category->slug)>{{ $category->parent ? $category->parent->localized('title').' › ' : '' }}{{ $category->localized('title') }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('category')" class="mt-1" />
            </div>
            {{-- The prefix, when the chosen category has one: a country, or one of its labels. Only the matching picker is sent. --}}
            <div x-show="prefix.type" x-cloak data-test="thread-prefix">
                <x-input-label for="prefix" :value="__('community.prefix.label')" />
                <template x-if="prefix.type === 'country'">
                    <div>@include('community._prefix-country')</div>
                </template>
                <template x-if="prefix.type === 'list'">
                    <select id="prefix" name="prefix" :required="prefix.required" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500">
                        <option value="">{{ __('community.prefix.none') }}</option>
                        <template x-for="(label, value) in prefix.choices" :key="value">
                            <option :value="value" x-text="label" :selected="value === @js(old('prefix'))"></option>
                        </template>
                    </select>
                </template>
                <p class="mt-1 text-xs text-gray-500" x-text="prefix.required ? @js(__('community.prefix.required')) : @js(__('community.prefix.optional'))"></p>
                <x-input-error :messages="$errors->get('prefix')" class="mt-1" />
            </div>
            <div>
                <x-input-label for="title" :value="__('community.create.title')" />
                <x-text-input id="title" name="title" :value="old('title')" required minlength="8" maxlength="150" class="mt-1 block w-full" />
                <p class="mt-1 text-xs text-gray-500">{{ __('community.create.title_hint') }}</p>
                <x-input-error :messages="$errors->get('title')" class="mt-1" />
            </div>
            <x-community.editor :label="__('community.create.body')" :value="old('body')" :rows="10" :minlength="10" draft-key="community-new-thread" />
            @if (app(\App\Billing\Entitlements::class)->allows(auth()->user(), 'community_pictures'))
                    <div>
                        <label for="images" class="text-sm font-medium text-gray-700">{{ __('community.images.label') }}</label>
                        <input id="images" name="images[]" type="file" multiple accept="image/png,image/jpeg,image/webp" class="mt-1 block text-sm">
                        <p class="mt-1 text-xs text-gray-500">{{ __('community.images.hint', ['count' => \App\Models\ForumAttachment::MAX_PER_POST, 'mb' => \App\Models\ForumAttachment::MAX_KB / 1024]) }}</p>
                        <x-input-error :messages="array_merge($errors->get('images'), $errors->get('images.*') ? array_merge(...array_values($errors->get('images.*'))) : [])" class="mt-1" />
                    </div>
                    @endif
            <p class="rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-800">{{ __('community.create.privacy') }}</p>
            <x-primary-button>{{ __('community.create.submit') }}</x-primary-button>
        </form>
    </div>
</x-layouts.public>
