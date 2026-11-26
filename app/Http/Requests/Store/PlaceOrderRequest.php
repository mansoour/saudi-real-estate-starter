<?php

namespace App\Http\Requests\Store;

use App\Billing\Payments\Checkout;
use App\Models\Order;
use App\Settings\SettingsService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Checkout's form: who orders, where it goes (only when something is shipped), how it is
 * shipped and paid, and a note. Whether the shipping method and the way to pay are offered
 * for this cart and address is checked when the order is placed.
 */
class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');
        if (filled($phone)) {
            $this->merge(['phone' => Checkout::normalizeMobile((string) $phone) ?? $phone]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $phoneRequired = (bool) app(SettingsService::class)->get('store.phone_required');

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'phone' => [$phoneRequired ? 'required' : 'nullable', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'ships' => ['boolean'],
            'address' => ['array', 'required_if:ships,1'],
            'address.country' => ['required_if:ships,1', 'nullable', 'string', 'size:2', 'alpha'],
            'address.city' => ['required_if:ships,1', 'nullable', 'string', 'max:80'],
            'address.district' => ['nullable', 'string', 'max:80'],
            'address.street' => ['required_if:ships,1', 'nullable', 'string', 'max:160'],
            'address.building' => ['nullable', 'string', 'max:40'],
            'address.postal_code' => ['nullable', 'string', 'max:12'],
            'address.notes' => ['nullable', 'string', 'max:300'],
            'shipping_method_id' => ['required_if:ships,1', 'nullable', 'integer'],
            'payment_method' => ['required', Rule::in(Order::PAYMENT_METHODS)],
            'payment_account_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:1000'],
            'whatsapp_updates' => ['boolean'],
            'save_address' => ['boolean'],
            'terms' => ['accepted'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return collect(['name', 'email', 'phone', 'address.country', 'address.city', 'address.street', 'shipping_method_id', 'payment_method', 'terms'])
            ->mapWithKeys(fn (string $field) => [$field => __('store.checkout.fields.'.str_replace('address.', '', $field))])->all();
    }
}
