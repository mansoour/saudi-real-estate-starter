<?php

namespace App\Settings;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Reads settings with their defaults (cached as a plain array) and writes changes
 * with an audit entry. Resolve it from the container: app(SettingsService::class)->get('key').
 */
class SettingsService
{
    private const CACHE_KEY = 'saas.settings.v1';

    /** @var array<string, mixed>|null The stored values, read once per request. */
    private ?array $stored = null;

    public function __construct(
        private readonly SettingsRegistry $registry,
        private readonly AuditLogger $audit,
    ) {}

    public function get(string $key): mixed
    {
        $definition = $this->registry->get($key);
        $stored = $this->stored();

        return array_key_exists($key, $stored) ? $definition->cast($stored[$key]) : $definition->default;
    }

    /**
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = [];

        foreach ($this->registry->all() as $key => $definition) {
            $values[$key] = $this->get($key);
        }

        return $values;
    }

    /**
     * Applies already-validated values. Returns the keys that changed.
     *
     * @param  array<string, mixed>  $values
     * @return list<string>
     */
    public function update(array $values, User $actor): array
    {
        $changes = [];

        foreach ($values as $key => $value) {
            $definition = $this->registry->get($key);
            $new = $definition->cast($value);
            $old = $this->get($key);

            if ($new === $old) {
                continue;
            }

            $changes[$key] = ['from' => $old, 'to' => $new];
        }

        if ($changes === []) {
            return [];
        }

        DB::transaction(function () use ($changes, $actor) {
            foreach ($changes as $key => $change) {
                if ($change['to'] === $this->registry->get($key)->default) {
                    DB::table('settings')->where('key', $key)->delete();

                    continue;
                }

                DB::table('settings')->updateOrInsert(
                    ['key' => $key],
                    ['value' => json_encode($change['to']), 'updated_by' => $actor->getKey(), 'updated_at' => now(), 'created_at' => now()],
                );
            }

            $this->audit->record('settings.updated', metadata: ['changes' => $changes], actor: $actor);
        });

        Cache::forget(self::CACHE_KEY);
        $this->stored = null;

        return array_keys($changes);
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        return $this->stored ??= Cache::rememberForever(self::CACHE_KEY, fn () => DB::table('settings')
            ->pluck('value', 'key')
            ->map(fn (?string $json) => $json === null ? null : json_decode($json, true))
            ->all());
    }
}
