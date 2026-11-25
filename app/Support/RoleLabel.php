<?php

namespace App\Support;

use Illuminate\Support\Facades\Lang;

/**
 * A role's display name: the translation for the built-in roles, otherwise the name
 * staff gave it.
 */
class RoleLabel
{
    public static function of(string $name): string
    {
        $key = "admin.roles_admin.names.{$name}";

        return Lang::has($key) ? __($key) : $name;
    }
}
