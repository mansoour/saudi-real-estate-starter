{{-- One knowledge note: title and text in Arabic (and optionally English), an optional end date. --}}
@php($key = $note->exists ? $note->id : 'new')
<form method="POST" action="{{ $note->exists ? route('admin.knowledge.notes.update', $note) : route('admin.knowledge.notes.store') }}" class="space-y-3 text-sm">
    @csrf
    @if ($note->exists) @method('PUT') @endif
    <div class="grid gap-3 lg:grid-cols-2">
        @foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $direction)
            <div lang="{{ $locale }}" class="space-y-2">
                <div>
                    <x-input-label :for="'title-'.$locale.'-'.$key" :value="__('knowledge.admin.notes.title_in.'.$locale)" />
                    <x-text-input :id="'title-'.$locale.'-'.$key" :name="'title_'.$locale" :value="$note->{'title_'.$locale}" :dir="$direction" class="mt-1 block w-full text-sm" :required="$locale === 'ar'" />
                </div>
                <div>
                    <x-input-label :for="'body-'.$locale.'-'.$key" :value="__('knowledge.admin.notes.body_in.'.$locale)" />
                    <textarea id="body-{{ $locale }}-{{ $key }}" name="body_{{ $locale }}" rows="5" dir="{{ $direction }}" @if ($locale === 'ar') required @endif
                              class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">{{ $note->{'body_'.$locale} }}</textarea>
                </div>
            </div>
        @endforeach
    </div>
    <div class="flex flex-wrap items-end gap-3">
        <div>
            <x-input-label :for="'until-'.$key" :value="__('knowledge.admin.notes.valid_until')" />
            <x-text-input :id="'until-'.$key" name="valid_until" type="date" :value="$note->valid_until?->format('Y-m-d')" dir="ltr" class="mt-1 block text-sm" />
        </div>
        <label class="flex items-center gap-2 pb-2">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked($note->is_active) class="rounded border-gray-300">
            {{ __('knowledge.admin.notes.on') }}
        </label>
        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
    </div>
    <p class="text-xs text-gray-500">{{ __('knowledge.admin.notes.hint') }}</p>
</form>
