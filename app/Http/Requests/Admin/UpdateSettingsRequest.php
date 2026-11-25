<?php

namespace App\Http\Requests\Admin;

use App\Localization\LocaleRegistry;
use App\Settings\SettingsRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Rules come from the registry; unknown keys are ignored by validated().
     *
     * @return array<string, mixed>
     */
    /** Setting groups this form may write. */
    private const GROUPS = ['general', 'search', 'contact', 'security', 'community', 'blog', 'storage', 'engagement', 'maintenance', 'appearance', 'extension', 'live_cards', 'partners', 'checkouts', 'telegram_posts'];

    public function rules(): array
    {
        $rules = ['settings' => ['required', 'array']];

        foreach (app(SettingsRegistry::class)->all() as $key => $definition) {
            $rules['settings.'.$this->field($key)] = $definition->validationRules();

            if ($definition->type === 'choices') {
                $rules['settings.'.$this->field($key).'.*'] = ['nullable', 'string'];
            }

            if ($definition->type === 'locale') {
                $rules['settings.'.$this->field($key)][] = Rule::in(app(LocaleRegistry::class)->codes());
            }

            if ($definition->type === 'localized') {
                foreach (app(LocaleRegistry::class)->codes() as $code) {
                    $rules['settings.'.$this->field($key).'.'.$code] = ['nullable', 'string', ...$definition->rules];
                }
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [];

        foreach (app(SettingsRegistry::class)->all() as $key => $definition) {
            $attributes['settings.'.$this->field($key)] = __($definition->labelKey());
        }

        return $attributes;
    }

    /**
     * @return array<string, mixed>
     */
    public function settingValues(): array
    {
        $submitted = $this->validated('settings');
        $values = [];

        foreach (app(SettingsRegistry::class)->all() as $key => $definition) {
            // Payments, storage places, page visibility and staff alerts belong to their own pages and permissions.
            if (! in_array($definition->group, self::GROUPS, true)) {
                continue;
            }
            if (array_key_exists($this->field($key), $submitted)) {
                $values[$key] = $submitted[$this->field($key)];
            }
        }

        return $values;
    }

    // Dots would be read as nesting by the validator, so form fields use underscores.
    private function field(string $key): string
    {
        return str_replace('.', '_', $key);
    }
}
