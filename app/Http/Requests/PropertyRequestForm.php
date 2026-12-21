<?php

namespace App\Http\Requests;

use App\Services\Properties\PropertyRequests;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A visitor's request: the kind comes from the page (its route's `kind`), or, on a property's
 * page, from the form (a viewing or interest). `website` is a honeypot.
 */
class PropertyRequestForm extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function kind(): string
    {
        $fromRoute = $this->route('kind');

        return is_string($fromRoute) ? $fromRoute : (string) $this->input('kind');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = app(PropertyRequests::class)->rules($this->kind(), $this->ip());
        if (! is_string($this->route('kind'))) {
            $rules['kind'] = ['required', 'string', Rule::in(PropertyRequests::PROPERTY_KINDS)];
        }

        return $rules;
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => app(PropertyRequests::class)->checkDetails($validator)];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['recaptcha_token.required' => __('ui.recaptcha.failed')];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $fields = (array) __('requests.fields');

        return array_filter($fields, 'is_string') + ['photos.*' => (string) __('requests.fields.photos')];
    }
}
