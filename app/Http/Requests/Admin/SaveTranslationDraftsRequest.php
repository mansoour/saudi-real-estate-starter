<?php

namespace App\Http\Requests\Admin;

use App\Localization\TranslationInventory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * drafts[group][dotted.key] = value. Keys contain dots, which the validator would read
 * as nesting, so the shape is checked here instead of with wildcard rules.
 */
class SaveTranslationDraftsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['drafts' => ['required', 'array']];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $groups = app(TranslationInventory::class)->groups();

            foreach ((array) $this->input('drafts') as $group => $lines) {
                if (! in_array($group, $groups, true) || ! is_array($lines)) {
                    $validator->errors()->add('drafts', __('admin.translations.problems.unknown_key'));

                    return;
                }

                foreach ($lines as $key => $value) {
                    if (! is_string($key) || ($value !== null && ! is_string($value)) || mb_strlen((string) $value) > 5000) {
                        $validator->errors()->add("drafts.{$group}.{$key}", __('admin.translations.problems.invalid'));
                    }
                }
            }
        }];
    }
}
