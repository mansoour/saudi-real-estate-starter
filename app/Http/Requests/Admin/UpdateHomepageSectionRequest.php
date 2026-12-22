<?php

namespace App\Http\Requests\Admin;

use App\Branding\Hero;
use App\Branding\Homepage;
use App\Enums\Permission;
use App\Localization\LocaleRegistry;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateHomepageSectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permission::BrandingManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $section = $this->route('section');
        $homepage = app(Homepage::class);
        $fields = array_map($homepage->field(...), $homepage->copyKeys($section));
        $locales = app(LocaleRegistry::class)->codes();
        $rules = ['enabled' => ['required', 'boolean'], 'texts' => ['sometimes', 'array:'.implode(',', $fields)]];
        foreach ($fields as $field) {
            $rules['texts.'.$field] = ['sometimes', 'array:'.implode(',', $locales)];
            foreach ($locales as $locale) {
                $rules["texts.{$field}.{$locale}"] = ['nullable', 'string', 'max:2000'];
            }
        }
        if ($section === 'stats') {
            $rules += ['animate' => ['required', 'boolean'], 'metrics' => ['sometimes', 'array', 'max:3'], 'metrics.*' => ['string', 'distinct', Rule::in(Homepage::METRICS)]];
            $rules['figures'] = ['sometimes', 'array:'.implode(',', Homepage::METRICS)];
            foreach (Homepage::METRICS as $metric) {
                $rules["figures.{$metric}.mode"] = ['sometimes', Rule::in(Homepage::STAT_MODES)];
                $rules["figures.{$metric}.value"] = ['nullable', 'integer', 'min:0', 'max:1000000000'];
            }
        }
        if ($section === 'about') {
            $rules['layout'] = ['sometimes', Rule::in(Homepage::ABOUT_LAYOUTS)];
        }
        if ($section === 'final') {
            $rules['background'] = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120', 'dimensions:min_width=640,max_width=6000,max_height=4000'];
            $rules['remove_background'] = ['sometimes', 'boolean'];
            $rules['overlay'] = ['sometimes', 'integer', 'min:0', 'max:90'];
        }
        if (in_array($section, Homepage::IMAGE_SECTIONS, true)) {
            $rules['image'] = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:8192', 'dimensions:min_width=800,max_width=6000,max_height=4000'];
            $rules['remove_image'] = ['sometimes', 'boolean'];
        }
        if ($section === 'hero') {
            foreach (array_diff(Homepage::HERO_SLIDES, ['image']) as $slot) {
                $rules[$slot] = $rules['image'];
                $rules['remove_'.$slot] = ['sometimes', 'boolean'];
            }
            $rules['mirror'] = ['sometimes', 'boolean'];
            $rules['video_url'] = ['nullable', 'string', 'max:300', function (string $attribute, mixed $value, Closure $fail) {
                if (filled($value) && Hero::youtubeId((string) $value) === null) {
                    $fail(__('admin.homepage.video_invalid'));
                }
            }];
        }
        if ($section === 'testimonials') {
            $rules['show_samples'] = ['sometimes', 'required', 'boolean'];
        }
        if ($section === 'banner') {
            foreach (['ar', 'en'] as $locale) {
                $rules['banner_'.$locale] = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120', 'dimensions:min_width=320,max_width=6000,max_height=3000'];
                $rules['remove_'.$locale] = ['sometimes', 'boolean'];
                $rules['banner_'.$locale.'_url'] = ['nullable', 'string', 'max:500', $this->bannerLink()];
            }
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $attributes = ['enabled' => __('admin.homepage.enabled')];
        foreach (['ar', 'en'] as $locale) {
            $attributes['banner_'.$locale] = __('admin.homepage.banner_'.$locale);
            $attributes['banner_'.$locale.'_url'] = __('admin.homepage.banner_url').' ('.$locale.')';
        }
        $homepage = app(Homepage::class);
        foreach ($homepage->copyKeys($this->route('section')) as $key) {
            foreach (app(LocaleRegistry::class)->codes() as $locale) {
                $attributes['texts.'.$homepage->field($key).'.'.$locale] = __($key).' ('.$locale.')';
            }
        }

        return $attributes;
    }

    private function bannerLink(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || $value === '') {
                return;
            }
            $internal = preg_match('#^/(?![/\\\\])[^\s<>"\'\\\\]*$#D', $value) === 1;
            $external = str_starts_with($value, 'https://') && filter_var($value, FILTER_VALIDATE_URL) !== false && ! preg_match('/[\s<>"\']/', $value);
            if (! $internal && ! $external) {
                $fail(__('admin.homepage.banner_url_error'));
            }
        };
    }
}
