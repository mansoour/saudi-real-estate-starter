<?php

namespace App\Localization;

class TranslationAliases
{
    /** @return array<string, string> Legacy key => shared editable key. */
    public function all(): array
    {
        return config('translation_aliases', []);
    }

    public function canonical(string $key): string
    {
        return $this->all()[$key] ?? $key;
    }

    public function isAlias(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    public function isClientKey(string $key): bool
    {
        $groups = config('saas.localization.client_groups', []);
        if (in_array(strtok($key, '.'), $groups, true)) {
            return true;
        }

        foreach ($this->all() as $alias => $canonical) {
            if ($canonical === $key && in_array(strtok($alias, '.'), $groups, true)) {
                return true;
            }
        }

        return false;
    }
}
