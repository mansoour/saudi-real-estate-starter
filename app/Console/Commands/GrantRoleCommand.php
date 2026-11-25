<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Role;

#[Signature('saas:grant-role {email : Account email} {role : Role name, e.g. owner}')]
#[Description('Grant an administrative role to an existing account (audited)')]
class GrantRoleCommand extends Command
{
    public function handle(AuditLogger $audit): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error('No account uses that email address.');

            return self::FAILURE;
        }

        $role = Role::query()->where('name', $this->argument('role'))->where('guard_name', 'web')->first();

        if ($role === null) {
            $this->error('Unknown role. Available: '.Role::query()->pluck('name')->implode(', '));

            return self::FAILURE;
        }

        $user->assignRole($role);

        $audit->record('roles.granted', $user, ['role' => $role->name, 'via' => 'console']);

        $this->info("Granted {$role->name} to account #{$user->id}.");

        return self::SUCCESS;
    }
}
