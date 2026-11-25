<?php

namespace App\Http\Requests\Admin;

use App\Branding\Footer;
use App\Enums\Permission;
use App\Localization\LocaleRegistry;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFooterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can(Permission::BrandingManage->value);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $link = function (string $attribute, mixed $value, Closure $fail): void {
            if (filled($value) && ! Footer::validLink($value)) {
                $fail(__('admin.footer.url_error'));
            }
        };
        $rules = [
            'show_logo' => ['required', 'boolean'], 'show_tagline' => ['required', 'boolean'], 'show_payment_provider' => ['sometimes', 'boolean'],
            'seal_enabled' => ['required', 'boolean'], 'seal_token' => ['nullable', 'required_if_accepted:seal_enabled', 'string', 'regex:/^[A-Za-z0-9+\/=]{16,512}$/D'],
            'seal_pages' => ['sometimes', 'array'], 'seal_pages.*' => [Rule::in(Footer::SEAL_PAGES)],
            'seal_mobile' => ['sometimes', 'boolean'], 'seal_desktop' => ['sometimes', 'boolean'],
            'legal_url' => ['nullable', 'string', 'max:500', $link],
            'socials' => ['sometimes', 'array'], 'socials.*' => ['array:label,url,icon'],
            'socials.*.label' => ['required', 'string', 'max:80'], 'socials.*.url' => ['required', 'string', 'max:500', $link],
            'socials.*.icon' => ['required', Rule::in(Footer::ICONS)],
            'assets' => ['sometimes', 'array'], 'assets.*' => ['array:id,kind,label,url,enabled,upload'],
            'assets.*.id' => ['nullable', 'distinct', Rule::in(array_column(app(Footer::class)->all()['assets'], 'id'))],
            'assets.*.kind' => ['required', Rule::in(['payment', 'verification'])],
            'assets.*.label' => ['required', 'string', 'max:80'], 'assets.*.url' => ['nullable', 'string', 'max:500', $link],
            'assets.*.enabled' => ['required', 'boolean'],
            'assets.*.upload' => ['nullable', 'required_without:assets.*.id', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=24,max_width=2400,max_height=1600'],
            'stores' => ['required', 'array:chrome,apple,android'],
        ];
        foreach (array_keys(Footer::STORES) as $key) {
            $rules['stores.'.$key] = ['required', 'array:enabled,url'];
            $rules['stores.'.$key.'.enabled'] = ['required', 'boolean'];
            $rules['stores.'.$key.'.url'] = ['nullable', 'required_if_accepted:stores.'.$key.'.enabled', 'string', 'max:500', $link];
        }
        $locales = app(LocaleRegistry::class)->codes();
        foreach (['description', 'legal_text', 'contact_text'] as $key) {
            $rules[$key] = ['sometimes', 'array:'.implode(',', $locales)];
            foreach ($locales as $locale) {
                $rules[$key.'.'.$locale] = ['nullable', 'string', 'max:2000'];
            }
        }

        return $rules;
    }

    protected function prepareForValidation(): void
    {
        $token = $this->input('seal_token');
        if (is_string($token) && str_contains($token, '<') && preg_match('/data-token=["\']([A-Za-z0-9+\/=]+)["\']/', $token, $matches)) {
            $this->merge(['seal_token' => $matches[1]]);
        }
    }
}
