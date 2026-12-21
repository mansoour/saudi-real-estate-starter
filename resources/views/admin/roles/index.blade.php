<x-layouts.admin :title="__('admin.roles_admin.title')">
    <x-admin.section-tabs section="members" />
    <p class="text-sm text-gray-600">{{ __('admin.roles_admin.intro') }}</p>
    <x-admin.stats class="mt-4" data-test="roles-counts" :items="[
        ['label' => __('admin.roles_admin.counts.roles'), 'value' => $roles->count(), 'icon' => 'shield-check', 'tone' => 'brand'],
        ['label' => __('admin.roles_admin.counts.staff'), 'value' => (int) $roles->sum('users_count'), 'icon' => 'user-cog', 'tone' => 'brand'],
        ['label' => __('admin.roles_admin.counts.permissions'), 'value' => count($permissions), 'icon' => 'key-round', 'tone' => 'accent'],
    ]" />

    @if (session('status') && Lang::has('admin.roles_admin.status.'.session('status')))
        <p role="status" class="mt-4 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('admin.roles_admin.status.'.session('status')) }}</p>
    @endif

    <div class="mt-6 grid gap-4 lg:grid-cols-2">
        @foreach ($roles as $role)
            <article class="rounded-lg border border-gray-200 bg-white p-4" data-test="role-card">
                <div class="flex items-start justify-between gap-2">
                    <h2 class="font-semibold text-gray-900">{{ \App\Support\RoleLabel::of($role->name) }} <span class="font-mono text-xs text-gray-400" dir="ltr">{{ $role->name }}</span></h2>
                    <a href="{{ route('admin.members.index', ['role' => $role->name]) }}" class="text-xs text-brand-700 underline">{{ trans_choice('admin.roles_admin.members', $role->users_count, ['count' => $role->users_count]) }}</a>
                </div>

                @if ($role->name === \App\Http\Controllers\Admin\RoleController::OWNER)
                    <p class="mt-2 text-sm text-gray-600">{{ __('admin.roles_admin.owner_hint') }}</p>
                @else
                    <form method="POST" action="{{ route('admin.roles.update', $role) }}" class="mt-3 space-y-3 text-sm">
                        @csrf
                        @method('PUT')
                        <div>
                            <x-input-label :for="'role-name-'.$role->id" :value="__('admin.roles_admin.name')" />
                            <x-text-input :id="'role-name-'.$role->id" name="name" :value="$role->name" dir="ltr" required class="mt-1 block w-full" />
                        </div>
                        @include('admin.roles._permissions', ['selected' => $role->permissions->pluck('name')->all(), 'prefix' => 'role-'.$role->id])
                        <div class="flex items-center gap-3">
                            <x-primary-button>{{ __('admin.common.save') }}</x-primary-button>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('admin.roles.destroy', $role) }}" class="mt-2" onsubmit="return confirm(@js(__('admin.roles_admin.delete_confirm')))">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-sm text-red-700 underline">{{ __('admin.common.delete') }}</button>
                    </form>
                @endif
            </article>
        @endforeach
    </div>

    <form method="POST" action="{{ route('admin.roles.store') }}" class="mt-8 max-w-xl space-y-3 rounded-lg border border-gray-200 bg-white p-4 text-sm" data-test="add-role">
        @csrf
        <h2 class="font-semibold text-gray-900">{{ __('admin.roles_admin.add') }}</h2>
        <div>
            <x-input-label for="new-role-name" :value="__('admin.roles_admin.name')" />
            <x-text-input id="new-role-name" name="name" :value="old('name')" dir="ltr" required class="mt-1 block w-full" />
            <p class="mt-1 text-xs text-gray-500">{{ __('admin.roles_admin.name_hint') }}</p>
            <x-input-error :messages="$errors->get('name')" class="mt-1" />
        </div>
        @include('admin.roles._permissions', ['selected' => old('permissions', ['admin.access']), 'prefix' => 'new-role'])
        <x-primary-button>{{ __('admin.roles_admin.add') }}</x-primary-button>
    </form>
</x-layouts.admin>
