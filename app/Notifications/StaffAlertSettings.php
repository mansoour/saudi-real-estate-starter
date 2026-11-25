<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Who gets each staff alert (Admin → Staff alerts): on or off, the roles that receive
 * it, and its default channels (the site, email, Telegram). Cached as a plain array.
 */
class StaffAlertSettings
{
    private const CACHE_KEY = 'saas.staff_alerts.v1';

    /**
     * @return array<string, array{enabled: bool, roles: list<string>, in_app: bool, email: bool, telegram: bool}>
     */
    public function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => DB::table('staff_alert_settings')->get()
            ->mapWithKeys(fn ($row) => [$row->type => [
                'enabled' => (bool) $row->is_enabled,
                'roles' => array_values((array) json_decode((string) $row->roles, true)),
                'in_app' => (bool) $row->in_app,
                'email' => (bool) $row->email,
                'telegram' => (bool) ($row->telegram ?? false),
            ]])->all());
    }

    /**
     * @return array{enabled: bool, roles: list<string>, in_app: bool, email: bool, telegram: bool}
     */
    public function for(string $type): array
    {
        return $this->all()[$type] ?? ['enabled' => false, 'roles' => [], 'in_app' => true, 'email' => false, 'telegram' => false];
    }

    /**
     * Whether this person receives the alert: it is on, they work in administration, and
     * one of their roles is chosen for it.
     */
    public function receives(User $user, string $type): bool
    {
        $settings = $this->for($type);

        return $settings['enabled'] && $settings['roles'] !== [] && $user->can('admin.access') && $user->hasAnyRole($settings['roles']);
    }

    /**
     * @param  array{enabled: bool, roles: list<string>, in_app: bool, email: bool, telegram: bool}  $settings
     */
    public function save(string $type, array $settings, User $actor): void
    {
        DB::table('staff_alert_settings')->updateOrInsert(['type' => $type], [
            'is_enabled' => $settings['enabled'], 'roles' => json_encode(array_values($settings['roles'])),
            'in_app' => $settings['in_app'], 'email' => $settings['email'], 'telegram' => $settings['telegram'] ?? false,
            'updated_by' => $actor->id, 'updated_at' => now(),
        ]);
        Cache::forget(self::CACHE_KEY);
    }
}
