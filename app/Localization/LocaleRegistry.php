<?php

namespace App\Localization;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Locales from the `locales` table, cached as plain arrays (Laravel 13 cache stores
 * refuse to unserialize objects). `active()` is what visitors can choose; `find()`
 * also sees inactive locales (admin preview and translation work).
 */
class LocaleRegistry
{
    private const CACHE_KEY = 'saas.locales.v2';

    /** @var array<string, array{code: string, name: string, native_name: string, direction: string, plural_forms: int, is_active: bool}>|null */
    private ?array $locales = null;

    /**
     * @return array<string, array{code: string, name: string, native_name: string, direction: string, plural_forms: int, is_active: bool}>
     */
    public function all(): array
    {
        return $this->locales ??= Cache::rememberForever(self::CACHE_KEY, fn () => $this->load());
    }

    /**
     * @return array<string, array{code: string, name: string, native_name: string, direction: string, plural_forms: int, is_active: bool}>
     */
    public function active(): array
    {
        return array_filter($this->all(), fn (array $locale) => $locale['is_active']);
    }

    /**
     * @return array{code: string, name: string, native_name: string, direction: string, plural_forms: int, is_active: bool}|null
     */
    public function find(?string $code): ?array
    {
        return $code === null ? null : ($this->all()[$code] ?? null);
    }

    public function isActive(?string $code): bool
    {
        return (bool) ($this->find($code)['is_active'] ?? false);
    }

    public function direction(string $code): string
    {
        return $this->find($code)['direction'] ?? 'ltr';
    }

    public function pluralForms(string $code): int
    {
        return $this->find($code)['plural_forms'] ?? 2;
    }

    /**
     * Codes of active locales.
     *
     * @return list<string>
     */
    public function codes(): array
    {
        return array_keys($this->active());
    }

    public function flush(): void
    {
        $this->locales = null;
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, array{code: string, name: string, native_name: string, direction: string, plural_forms: int, is_active: bool}>
     */
    private function load(): array
    {
        try {
            if (! Schema::hasTable('locales')) {
                return $this->fallback();
            }

            $rows = DB::table('locales')
                ->orderBy('sort_order')
                ->orderBy('code')
                ->get(['code', 'name', 'native_name', 'direction', 'plural_forms', 'is_active']);
        } catch (Throwable) {
            // Before migrations run (fresh install, CI bootstrap) keep the source language usable.
            return $this->fallback();
        }

        $locales = [];

        foreach ($rows as $row) {
            $locales[$row->code] = [
                'code' => $row->code,
                'name' => $row->name,
                'native_name' => $row->native_name,
                'direction' => $row->direction === 'rtl' ? 'rtl' : 'ltr',
                'plural_forms' => (int) $row->plural_forms,
                'is_active' => (bool) $row->is_active,
            ];
        }

        return $locales ?: $this->fallback();
    }

    /**
     * @return array<string, array{code: string, name: string, native_name: string, direction: string, plural_forms: int, is_active: bool}>
     */
    private function fallback(): array
    {
        $code = config('app.fallback_locale', 'en');

        return [$code => ['code' => $code, 'name' => 'English', 'native_name' => 'English', 'direction' => 'ltr', 'plural_forms' => 2, 'is_active' => true]];
    }
}
