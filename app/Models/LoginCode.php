<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A sign-in code sent to an email or phone (App\Services\Auth\LoginCodes): hashed, single-use,
 * valid for a few minutes and a few tries. A code sent by Tawked keeps Tawked's id instead of a hash.
 */
#[Fillable(['channel', 'destination', 'code_hash', 'provider_id', 'attempts', 'expires_at', 'used_at', 'ip'])]
class LoginCode extends Model
{
    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'attempts' => 'integer'];
    }
}
