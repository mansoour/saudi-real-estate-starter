<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreLocaleRequest extends FormRequest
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
        return [
            // BCP 47 style: "fr", "ur", "pt-BR".
            'code' => ['required', 'string', 'regex:/^[a-z]{2,3}(-[A-Z]{2})?$/', 'unique:locales,code'],
            'name' => ['required', 'string', 'max:64'],
            'native_name' => ['required', 'string', 'max:64'],
            'direction' => ['required', 'in:ltr,rtl'],
            // CLDR plural categories the language uses (1–6); fixes how many forms plural strings need.
            'plural_forms' => ['required', 'integer', 'between:1,6'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => __('admin.translations.locale_code'),
            'name' => __('admin.translations.locale_name'),
            'native_name' => __('admin.translations.locale_native_name'),
            'direction' => __('admin.translations.locale_direction'),
            'plural_forms' => __('admin.translations.locale_plural_forms'),
        ];
    }
}
