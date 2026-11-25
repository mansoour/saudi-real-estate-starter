<?php

namespace App\Services\Telegram\App;

/**
 * A section asks for a form to be filled in the chat: which form, for which record (null
 * for a new one), and which of its questions (all of them when empty).
 */
final class FormStart
{
    /**
     * @param  list<string>  $keys
     */
    public function __construct(
        public readonly string $form,
        public readonly ?int $ref = null,
        public readonly array $keys = [],
    ) {}
}
