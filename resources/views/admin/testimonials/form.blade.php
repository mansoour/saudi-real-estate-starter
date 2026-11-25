<x-layouts.admin :title="$testimonial->exists ? __('admin.testimonials.edit') : __('admin.testimonials.new')">
    <a href="{{ route('admin.testimonials.index') }}" class="text-sm text-gray-600 underline">{{ __('admin.common.back') }}</a>

    <form method="POST" action="{{ $testimonial->exists ? route('admin.testimonials.update', $testimonial) : route('admin.testimonials.store') }}" enctype="multipart/form-data"
          class="mt-4 max-w-2xl space-y-5 rounded-lg border border-gray-200 bg-white p-5">
        @csrf
        @if ($testimonial->exists) @method('PUT') @endif

        <div>
            <x-input-label for="author_name" :value="__('admin.testimonials.fields.author_name')" />
            <x-text-input id="author_name" name="author_name" :value="old('author_name', $testimonial->author_name)" required maxlength="80" class="mt-1 block w-full" />
            <p class="mt-1 text-xs text-gray-500">{{ __('admin.testimonials.fields.author_name_hint') }}</p>
            <x-input-error :messages="$errors->get('author_name')" class="mt-1" />
        </div>

        <x-admin.localized-field name="author_title" :label="__('admin.testimonials.fields.author_title')" :value="old('author_title', $testimonial->author_title ?? [])" :hint="__('admin.testimonials.fields.author_title_hint')" />
        <x-admin.localized-field name="quote" :label="__('admin.testimonials.fields.quote')" :value="old('quote', $testimonial->quote ?? [])" textarea :rows="4" required :hint="__('admin.testimonials.fields.quote_hint')" />

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="rating" :value="__('admin.testimonials.fields.rating')" />
                <select id="rating" name="rating" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    <option value="">{{ __('admin.testimonials.fields.no_rating') }}</option>
                    @foreach (range(5, 1) as $stars)
                        <option value="{{ $stars }}" @selected((int) old('rating', $testimonial->rating) === $stars)>{{ $stars }} / 5</option>
                    @endforeach
                </select>
            </div>
            <div>
                <x-input-label for="sort_order" :value="__('admin.forums.fields.sort_order')" />
                <x-text-input id="sort_order" name="sort_order" type="number" min="0" max="1000" :value="old('sort_order', $testimonial->sort_order)" class="mt-1 block w-full" />
            </div>
        </div>

        <div>
            <x-input-label for="photo" :value="__('admin.testimonials.fields.photo')" />
            @if ($testimonial->photo_path)
                <label class="mt-1 flex items-center gap-1 text-xs text-red-700"><input type="checkbox" name="remove_photo" value="1" class="rounded border-gray-300"> {{ __('admin.forums.fields.remove_image') }}</label>
            @endif
            <input id="photo" name="photo" type="file" accept="image/png,image/jpeg,image/webp" class="mt-1 block text-sm">
            <x-input-error :messages="$errors->get('photo')" class="mt-1" />
        </div>

        <label class="flex items-start gap-2 rounded-md bg-amber-50 p-3 text-sm">
            <input type="hidden" name="consent_confirmed" value="0">
            <input type="checkbox" name="consent_confirmed" value="1" @checked(old('consent_confirmed', $testimonial->consent_confirmed)) class="mt-0.5 rounded border-gray-300">
            <span><span class="font-medium text-amber-900">{{ __('admin.testimonials.fields.consent') }}</span><span class="block text-xs text-amber-800">{{ __('admin.testimonials.fields.consent_hint') }}</span></span>
        </label>
        <label class="flex items-center gap-2 text-sm">
            <input type="hidden" name="is_published" value="0">
            <input type="checkbox" name="is_published" value="1" @checked(old('is_published', $testimonial->is_published)) class="rounded border-gray-300">
            {{ __('admin.testimonials.fields.publish') }}
        </label>
        <x-input-error :messages="$errors->get('is_published')" />
        <fieldset data-test="review-language">
            <legend class="text-sm font-medium text-gray-700">{{ __('admin.testimonials.language.title') }}</legend>
            <div class="mt-2 flex flex-wrap gap-2">
                @foreach (['' => 'both', 'ar' => 'ar', 'en' => 'en'] as $value => $label)
                    <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50">
                        <input type="radio" name="locale" value="{{ $value }}" @checked((string) old('locale', $testimonial->locale ?? '') === $value) class="border-gray-300 text-brand-600"> {{ __("admin.testimonials.language.{$label}") }}
                    </label>
                @endforeach
            </div>
            <p class="mt-1 text-xs text-gray-500">{{ __('admin.testimonials.language.hint') }}</p>
            <x-input-error :messages="$errors->get('locale')" class="mt-1" />
        </fieldset>
        <label class="flex items-center gap-2 text-sm">
            <input type="hidden" name="on_home" value="0">
            <input type="checkbox" name="on_home" value="1" @checked(old('on_home', $testimonial->exists ? $testimonial->on_home : true)) class="rounded border-gray-300">
            {{ __('admin.testimonials.on_home_field') }}
        </label>

        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
    </form>
</x-layouts.admin>
