<x-layouts.admin :title="__('knowledge.admin.nav.settings')">
    <x-admin.section-tabs section="knowledge" />
    @include('admin.knowledge._status')

    <p class="max-w-3xl text-sm text-gray-600">{{ __('knowledge.admin.settings.intro') }}</p>

    <form method="POST" action="{{ route('admin.knowledge.settings.update') }}" class="mt-4 max-w-3xl space-y-5 rounded-lg border border-gray-200 bg-white p-5" data-test="knowledge-settings">
        @csrf
        @method('PUT')

        @foreach (['general_enabled', 'personal_enabled'] as $switch)
            <label class="flex items-start gap-2 text-sm">
                <input type="hidden" name="{{ $switch }}" value="0">
                <input type="checkbox" name="{{ $switch }}" value="1" @checked($settings[$switch]) class="mt-0.5 rounded border-gray-300">
                <span><span class="font-medium text-gray-800">{{ __('knowledge.admin.settings.'.$switch) }}</span><span class="block text-xs text-gray-500">{{ __('knowledge.admin.settings.'.$switch.'_hint') }}</span></span>
            </label>
        @endforeach
        <p class="rounded-md bg-gray-50 px-3 py-2 text-xs text-gray-600">{{ __('knowledge.admin.settings.plans_note') }}
            @can(\App\Enums\Permission::FeaturesManage->value)<a href="{{ route('admin.features.index') }}" class="font-medium text-brand-700 underline">{{ __('knowledge.admin.settings.plans_link') }}</a>@endcan
        </p>

        <div class="grid gap-4 sm:grid-cols-3">
            @foreach (['hourly_limit' => '1', 'pause_hours' => '1', 'feedback_gap_minutes' => '1'] as $field => $step)
                <div>
                    <x-input-label :for="$field" :value="__('knowledge.admin.settings.'.$field)" />
                    <x-text-input :id="$field" :name="$field" type="number" min="0" :step="$step" :value="old($field, $settings[$field])" dir="ltr" class="mt-1 block w-32 text-sm" />
                    <p class="mt-1 text-xs text-gray-500">{{ __('knowledge.admin.settings.'.$field.'_hint') }}</p>
                </div>
            @endforeach
        </div>

        @foreach (['general_scope', 'personal_scope'] as $field)
            <div>
                <x-input-label :for="$field" :value="__('knowledge.admin.settings.'.$field)" />
                <textarea id="{{ $field }}" name="{{ $field }}" rows="3" dir="auto" placeholder="{{ __('knowledge.scope.'.str_replace('_scope', '', $field)) }}"
                          class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm">{{ old($field, $settings[$field] === __('knowledge.scope.'.str_replace('_scope', '', $field), [], 'en') ? '' : $settings[$field]) }}</textarea>
                <p class="mt-1 text-xs text-gray-500">{{ __('knowledge.admin.settings.scope_hint') }}</p>
            </div>
        @endforeach

        <div>
            <x-input-label for="instructions" :value="__('knowledge.admin.settings.instructions')" />
            <textarea id="instructions" name="instructions" rows="16" maxlength="4000" dir="auto" placeholder="{{ __('knowledge.admin.settings.instructions_placeholder') }}"
                      class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm" data-test="knowledge-instructions">{{ old('instructions', $settings['instructions']) }}</textarea>
            <p class="mt-1 text-xs text-gray-500">{{ __('knowledge.admin.settings.instructions_hint') }}</p>
            <x-input-error :messages="$errors->get('instructions')" class="mt-1" />
        </div>

        <details class="rounded-md border border-gray-200 p-3">
            <summary class="cursor-pointer text-sm font-medium text-gray-700">{{ __('knowledge.admin.settings.advanced') }}</summary>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                @foreach (['verified_match', 'knowledge_match'] as $field)
                    <div>
                        <x-input-label :for="$field" :value="__('knowledge.admin.settings.'.$field)" />
                        <x-text-input :id="$field" :name="$field" type="number" step="0.01" min="0" max="1" :value="old($field, $settings[$field])" dir="ltr" class="mt-1 block w-28 text-sm" />
                        <p class="mt-1 text-xs text-gray-500">{{ __('knowledge.admin.settings.'.$field.'_hint', ['default' => $defaults[$field]]) }}</p>
                    </div>
                @endforeach
            </div>
        </details>

        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
    </form>
</x-layouts.admin>
