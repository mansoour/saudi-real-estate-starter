<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Staff roles and their permissions. The owner role always has every permission and
 * cannot be changed or deleted; a role still given to someone cannot be deleted.
 */
class RoleController extends Controller
{
    public const OWNER = 'owner';

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.roles.index', [
            'roles' => Role::query()->with('permissions:id,name')->withCount('users')->orderByRaw('name = ? desc', [self::OWNER])->orderBy('name')->get(),
            'permissions' => Permission::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        self::assertGrantable($request->user(), $data['permissions'] ?? []);
        $role = Role::create(['name' => $data['name'], 'guard_name' => 'web']);
        $role->syncPermissions($data['permissions'] ?? []);
        $this->audit->record('roles.created', $role, ['name' => $role->name, 'permissions' => $data['permissions'] ?? []]);

        return redirect()->route('admin.roles.index')->with('status', 'role-saved');
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        abort_if($role->name === self::OWNER, 403);
        $data = $this->validated($request, $role);
        self::assertGrantable($request->user(), $data['permissions'] ?? []);
        $before = $role->permissions->pluck('name')->all();
        $role->update(['name' => $data['name']]);
        $role->syncPermissions($data['permissions'] ?? []);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->audit->record('roles.updated', $role, ['name' => $role->name, 'from' => $before, 'to' => $data['permissions'] ?? []]);

        return redirect()->route('admin.roles.index')->with('status', 'role-saved');
    }

    public function destroy(Role $role): RedirectResponse
    {
        if ($role->name === self::OWNER || $role->users()->exists()) {
            return back()->with('status', 'role-in-use');
        }

        $role->delete();
        $this->audit->record('roles.deleted', null, ['name' => $role->name]);

        return redirect()->route('admin.roles.index')->with('status', 'role-deleted');
    }

    /**
     * Only an owner grants permissions freely; anyone else can give a role only permissions
     * they hold themselves, so managing roles never becomes a way to reach every permission.
     *
     * @param  list<string>  $permissions
     */
    public static function assertGrantable(User $actor, array $permissions): void
    {
        if ($actor->hasRole(self::OWNER)) {
            return;
        }
        $missing = array_values(array_filter($permissions, fn (string $permission) => ! $actor->can($permission)));
        if ($missing !== []) {
            throw ValidationException::withMessages(['permissions' => __('admin.roles_admin.not_yours', ['permissions' => implode(', ', $missing)])]);
        }
    }

    /**
     * @return array{name: string, permissions?: list<string>}
     */
    private function validated(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9][a-z0-9_-]*$/', Rule::notIn([self::OWNER]),
                Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($role?->id)],
            'permissions' => ['array'],
            'permissions.*' => [Rule::in(array_map(fn (Permission $p) => $p->value, Permission::cases()))],
        ], ['name.regex' => __('admin.common.code_invalid')]);
    }
}
