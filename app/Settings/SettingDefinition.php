<?php

namespace App\Settings;

final readonly class SettingDefinition
{
    /**
     * @param  'string'|'email'|'integer'|'decimal'|'boolean'|'choice'|'localized'|'locale'  $type  `localized`
     *                                                                                              holds one text per active language;
     *                                                                                              `decimal` a number with up to two decimals.
     * @param  list<string>  $rules  Validation rules for the value (besides type); for
     *                               `localized`, the rules of each language's text.
     * @param  list<string>  $options  Allowed values of a `choice`.
     */
    public function __construct(
        public string $key,
        public string $type,
        public mixed $default,
        public array $rules = [],
        public bool $nullable = true,
        public string $group = 'general',
        public array $options = [],
    ) {}

    public function field(): string
    {
        return str_replace('.', '_', $this->key);
    }

    public function labelKey(): string
    {
        return 'admin.settings.fields.'.$this->field().'.label';
    }

    public function hintKey(): string
    {
        return 'admin.settings.fields.'.$this->field().'.hint';
    }

    /**
     * @return list<string>
     */
    public function validationRules(): array
    {
        $typeRule = match ($this->type) {
            'email' => 'email:rfc',
            'integer' => 'integer',
            'decimal' => 'decimal:0,2',
            'boolean' => 'boolean',
            'localized' => 'array',
            'locale' => 'string',
            'choice' => 'in:'.implode(',', $this->options),
            'choices' => 'array',
            default => 'string',
        };

        // `sometimes`: a setting left out of a submission stays unchanged.
        return ['sometimes', $this->nullable ? 'nullable' : 'required', $typeRule, ...($this->type === 'localized' ? [] : $this->rules)];
    }

    public function cast(mixed $value): mixed
    {
        if ($this->type === 'localized') {
            $texts = array_filter(is_array($value) ? $value : [], fn ($text) => is_string($text) && trim($text) !== '');

            return $texts === [] ? $this->default : array_map('trim', $texts);
        }

        // Several of the options (ticked boxes): only known ones, in the options' order.
        if ($this->type === 'choices') {
            return array_values(array_intersect($this->options, array_filter((array) $value, 'is_string')));
        }

        if ($value === null || $value === '') {
            return $this->nullable ? null : $this->default;
        }

        return match ($this->type) {
            'integer' => (int) $value,
            'decimal' => round((float) $value, 2),
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            default => (string) $value,
        };
    }
}
