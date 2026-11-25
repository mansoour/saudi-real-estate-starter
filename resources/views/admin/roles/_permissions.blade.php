{{-- Permission checkboxes by area, each with what it allows. Expects $selected (permission names) and $prefix (id prefix). --}}
<fieldset>
    <legend class="text-xs font-medium text-gray-700">{{ __('admin.roles_admin.permissions') }}</legend>
    <div class="mt-2 space-y-3">
        @foreach (\App\Enums\Permission::grouped() as $group => $permissions)
            <div data-test="permission-group-{{ $group }}">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ __("admin.permission_groups.{$group}") }}</p>
                <div class="mt-1 grid gap-1.5 sm:grid-cols-2">
                    @foreach ($permissions as $permission)
                        @php($id = $prefix.'-'.str_replace('.', '-', $permission->value))
                        <label class="flex items-start gap-2 text-xs" for="{{ $id }}">
                            <input id="{{ $id }}" type="checkbox" name="permissions[]" value="{{ $permission->value }}" @checked(in_array($permission->value, $selected, true)) class="mt-0.5 rounded border-gray-300">
                            <span><span class="font-medium text-gray-800">{{ __($permission->labelKey()) }}</span><span class="block text-gray-500">{{ __($permission->hintKey()) }}</span></span>
                        </label>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
</fieldset>
