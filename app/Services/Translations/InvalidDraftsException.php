<?php

namespace App\Services\Translations;

use RuntimeException;

/**
 * A saved draft no longer passes validation (usually because its English source
 * changed), so the locale cannot be published until it is fixed.
 */
class InvalidDraftsException extends RuntimeException
{
    public function __construct(public readonly string $locale, public readonly string $entry)
    {
        parent::__construct("Draft [{$entry}] for [{$locale}] fails validation.");
    }
}
