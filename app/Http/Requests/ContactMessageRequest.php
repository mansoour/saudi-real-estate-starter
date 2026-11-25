<?php

namespace App\Http\Requests;

use App\Models\SupportConversation;
use App\Security\Recaptcha;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContactMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `website` is a honeypot: hidden from people, filled in by simple bots.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'topic' => ['required', 'string', Rule::in(SupportConversation::TOPICS)],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'website' => ['nullable', 'string', 'max:0'],
            // Required while reCAPTCHA is on, so leaving the field out does not skip the check.
            'recaptcha_token' => [Rule::requiredIf(fn () => app(Recaptcha::class)->enabledFor('contact')), function (string $attribute, mixed $value, \Closure $fail) {
                if (! app(Recaptcha::class)->passes('contact', is_string($value) ? $value : null, $this->ip())) {
                    $fail(__('ui.recaptcha.failed'));
                }
            }],
        ];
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
        return [
            'name' => __('public.contact.fields.name'),
            'email' => __('public.contact.fields.email'),
            'topic' => __('public.contact.fields.topic'),
            'message' => __('public.contact.fields.message'),
        ];
    }
}
