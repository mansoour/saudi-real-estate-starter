<?php

namespace App\Http\Requests\Store;

use App\Billing\Payments\Checkout;
use App\Store\Shipping\ShippingRates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A saved address (Account → Addresses): the same fields as checkout's, in a country the store
 * ships to.
 */
class SaveAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'country' => strtoupper((string) $this->input('country')),
            ...(filled($this->input('phone')) ? ['phone' => Checkout::normalizeMobile((string) $this->input('phone')) ?? $this->input('phone')] : []),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $countries = app(ShippingRates::class)->countries();

        return [
            'label' => ['nullable', 'string', 'max:40'],
            'name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'country' => ['required', 'string', 'size:2', 'alpha', ...($countries !== [] ? [Rule::in($countries)] : [])],
            'city' => ['required', 'string', 'max:80'],
            'district' => ['nullable', 'string', 'max:80'],
            'street' => ['required', 'string', 'max:160'],
            'building' => ['nullable', 'string', 'max:40'],
            'postal_code' => ['nullable', 'string', 'max:12'],
            'notes' => ['nullable', 'string', 'max:300'],
            'is_default' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return collect(['label', 'name', 'phone', 'country', 'city', 'district', 'street', 'building', 'postal_code', 'notes'])
            ->mapWithKeys(fn (string $field) => [$field => __('store.addresses.fields.'.$field)])->all();
    }
}
