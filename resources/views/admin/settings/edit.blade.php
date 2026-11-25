<x-layouts.admin :title="__('admin.settings.title')">
    <p class="text-sm text-gray-600">{{ __('admin.settings.intro') }}</p>

    @if (session('status') === 'settings-saved')
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.settings.saved') }}</p>
    @elseif (session('status') === 'settings-unchanged')
        <p role="status" class="mt-4 rounded-md bg-gray-100 px-3 py-2 text-sm text-gray-700">{{ __('admin.settings.unchanged') }}</p>
    @endif

    @php
        // Open the tab named in the address (#settings-security), else the one with an error, else the first.
        $errorGroup = collect($groups)->keys()->first(fn ($group) => collect($groups[$group])->contains(fn ($definition) => $errors->has('settings.'.$definition->field()) || $errors->has('settings.'.$definition->field().'.*')));
        $firstGroup = $errorGroup ?? array_key_first($groups);
    @endphp
    <div data-keep-tab x-data="{ tab: @js($firstGroup), open(group) { this.tab = group; history.replaceState(null, '', '#settings-' + group); } }"
         x-init="const fromHash = location.hash.replace('#settings-', ''); if (@js(array_keys($groups)).includes(fromHash) && ! @js((bool) $errorGroup)) { tab = fromHash; }">
        <div role="tablist" aria-label="{{ __('admin.settings.sections') }}" class="admin-tabs mt-4 flex gap-1 overflow-x-auto border-b border-gray-200">
            @foreach ($groups as $group => $definitions)
                <button type="button" role="tab" id="tab-{{ $group }}" aria-controls="settings-{{ $group }}" data-test="tab-{{ $group }}"
                        :aria-selected="(tab === @js($group)).toString()" :tabindex="tab === @js($group) ? 0 : -1"
                        @click="open(@js($group))"
                        class="-mb-px inline-flex shrink-0 items-center whitespace-nowrap rounded-t-lg gap-1.5 border-b-2 px-3 py-2 text-sm font-medium"
                        :class="tab === @js($group) ? 'border-brand-600 bg-brand-50 text-brand-800' : 'border-transparent text-gray-600 hover:bg-gray-50 hover:text-gray-900'">
                    @svg('lucide-'.$icons[$group], 'h-4 w-4', ['aria-hidden' => 'true'])
                    {{ __("admin.settings.groups.{$group}.title") }}
                </button>
            @endforeach
        </div>

    <form method="POST" action="{{ route('admin.settings.update') }}" class="mt-6 max-w-2xl space-y-8">
        @csrf
        @method('PUT')

        @foreach ($groups as $group => $definitions)
            <section id="settings-{{ $group }}" role="tabpanel" aria-labelledby="tab-{{ $group }}" x-show="tab === @js($group)" @if ($group !== $firstGroup) x-cloak @endif
                     class="space-y-5 rounded-lg border border-gray-200 bg-white p-5" data-test="settings-{{ $group }}">
                @include('admin.settings._group')
            </section>
        @endforeach

        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
    </form>
    </div>
</x-layouts.admin>
