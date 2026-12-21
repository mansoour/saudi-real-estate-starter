<x-layouts.admin :title="__('places.admin.types_title')">
    <p class="max-w-3xl text-sm text-gray-600">{{ __('places.admin.types_intro') }}</p>
    @include('admin.cities._status')

    <ul class="mt-6 divide-y divide-gray-100 overflow-hidden rounded-lg border border-gray-200 bg-white" data-test="type-list">
        @foreach ($types as $type)
            <li class="px-4 py-3" x-data="{ open: false }" data-test="type-row">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-medium text-gray-900">{{ $type->localized('name') }} <span class="ms-1 font-mono text-xs text-gray-400" dir="ltr">{{ $type->code }}</span></p>
                        <p class="text-xs text-gray-500">{{ trans_choice('places.admin.used_by', $usage[$type->id], ['count' => $usage[$type->id]]) }}@unless ($type->has_rooms) · {{ __('places.admin.no_rooms') }}@endunless</p>
                    </div>
                    <div class="flex items-center gap-2 text-xs">
                        <span @class(['rounded-full px-2 py-0.5 font-medium', 'bg-green-50 text-green-700' => $type->is_active, 'bg-gray-100 text-gray-600' => ! $type->is_active])>{{ $type->is_active ? __('places.admin.shown') : __('places.admin.hidden') }}</span>
                        <button type="button" class="rounded-md px-2 py-1 text-brand-700 ring-1 ring-gray-200 hover:bg-gray-50" @click="open = ! open" :aria-expanded="open.toString()">{{ __('admin.common.edit') }}</button>
                        @if ($usage[$type->id] === 0)
                            <form method="POST" action="{{ route('admin.property-types.destroy', $type) }}" onsubmit="return confirm(@js(__('places.admin.delete_confirm')))">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded-md px-2 py-1 text-red-700 ring-1 ring-gray-200 hover:bg-red-50">{{ __('admin.common.delete') }}</button>
                            </form>
                        @endif
                    </div>
                </div>
                <form method="POST" action="{{ route('admin.property-types.update', $type) }}" class="mt-3 rounded-lg bg-gray-50 p-4" x-show="open" x-cloak>
                    @csrf
                    @method('PUT')
                    @include('admin.cities._fields', ['item' => $type, 'rooms' => true, 'prefix' => 'type-'.$type->id])
                    <x-primary-button class="mt-3">{{ __('places.admin.save') }}</x-primary-button>
                </form>
            </li>
        @endforeach
    </ul>

    <form method="POST" action="{{ route('admin.property-types.store') }}" class="mt-6 rounded-lg border border-gray-200 bg-white p-5" data-test="type-create">
        @csrf
        <h2 class="mb-3 font-semibold text-gray-900">{{ __('places.admin.add_type') }}</h2>
        @include('admin.cities._fields', ['item' => null, 'rooms' => true, 'prefix' => 'new-type'])
        <p class="mt-2 text-xs text-gray-500">{{ __('places.admin.code_hint') }}</p>
        <x-primary-button class="mt-3">{{ __('places.admin.add') }}</x-primary-button>
    </form>
</x-layouts.admin>
