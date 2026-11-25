<x-layouts.admin :title="__('admin.nav.extension')">
    <x-admin.section-tabs section="extension" />

    @if (session('status') === 'settings-saved')
        <p role="status" class="mb-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.settings.saved') }}</p>
    @elseif (session('status') === 'settings-unchanged')
        <p role="status" class="mb-4 rounded-md bg-gray-100 px-3 py-2 text-sm text-gray-700">{{ __('admin.settings.unchanged') }}</p>
    @endif

    <form method="POST" action="{{ route('admin.settings.update') }}" class="max-w-2xl space-y-5 rounded-xl border border-gray-200 bg-white p-5" data-test="extension-settings">
        @csrf
        @method('PUT')
        <input type="hidden" name="back" value="extension">
        @include('admin.settings._group', ['group' => 'extension'])
        <x-primary-button>{{ __('ui.actions.save') }}</x-primary-button>
    </form>
</x-layouts.admin>
