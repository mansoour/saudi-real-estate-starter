<?php

namespace App\Services\Telegram\App;

use Closure;

/**
 * One question of a form filled in the chat. Its type says how the answer is given:
 * text, longtext, number, date (YYYY-MM-DD), cdate (a date that may be Hijri, saved as
 * {input, calendar}), month (YYYY-MM), choice and bool (buttons), country, countries (several,
 * ticked), or file (a PDF or Word document sent to the bot).
 */
final class FormField
{
    /**
     * @param  array<string, string>  $options  value => label, for choice and bool
     * @param  'int'|'bool'|null  $cast  how a chosen value is saved
     * @param  (Closure(array<string, mixed>): bool)|null  $when  asked only when this holds for the answers so far
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $type = 'text',
        public readonly array $options = [],
        public readonly ?string $cast = null,
        public readonly ?string $hint = null,
        public readonly bool $optional = true,
        public readonly bool $secret = false,
        public readonly ?Closure $when = null,
    ) {}

    /** @param  array<string, mixed>  $values */
    public function applies(array $values): bool
    {
        return $this->when === null || (bool) ($this->when)($values);
    }

    /** Typed answers of these types are written out; the rest are buttons. */
    public function typed(): bool
    {
        return in_array($this->type, ['text', 'longtext', 'number', 'date', 'cdate', 'month'], true);
    }

    /** A chosen value as it is saved. */
    public function value(string $chosen): mixed
    {
        return match ($this->cast) {
            'int' => (int) $chosen,
            'bool' => $chosen === '1',
            default => $chosen,
        };
    }
}
