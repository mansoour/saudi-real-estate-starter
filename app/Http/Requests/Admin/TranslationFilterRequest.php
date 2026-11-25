<?php

namespace App\Http\Requests\Admin;

use App\Localization\TranslationInventory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TranslationFilterRequest extends FormRequest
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
            'group' => ['nullable', Rule::in(app(TranslationInventory::class)->groups())],
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', 'missing', 'drafts'])],
        ];
    }
}
