<?php

namespace App\Http\Requests\Admin;

use App\Branding\Hero;
use App\Enums\Permission;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateHeroRequest extends FormRequest
{
    private const HEX = 'regex:/^#[0-9a-fA-F]{6}$/D';

    public function authorize(): bool
    {
        return $this->user()->can(Permission::BrandingManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $library = app(Hero::class)->libraryValues();
        $foreground = ['nullable', 'file', 'mimes:png,webp', 'max:4096', 'dimensions:min_width=80,max_width=4000,max_height=4000'];

        $rules = [
            'enabled' => ['required', 'boolean'],
            'animations' => ['required', 'boolean'],
            'autoplay' => ['required', 'boolean'],
            'show_scene_buttons' => ['required', 'boolean'],
            'show_pause_button' => ['required', 'boolean'],
            'duration' => ['required', 'integer', 'between:4,20'],
            'logo' => ['sometimes', 'array:enabled,scroll,trigger,width,target_width,blur,image'],
            'logo.enabled' => ['required_with:logo', 'boolean'],
            'logo.scroll' => ['required_with:logo', 'boolean'],
            'logo.trigger' => ['required_with:logo', 'integer', 'between:40,95'],
            'logo.width' => ['required_with:logo', 'integer', 'between:100,240'],
            'logo.target_width' => ['required_with:logo', 'integer', 'between:32,96'],
            'logo.blur' => ['required_with:logo', 'integer', 'between:0,10'],
            // A logo picture for the hero only; without one the site logo (Branding) is shown.
            'logo_upload' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=120,max_width=4000,max_height=4000'],
            'logo_image_remove' => ['sometimes', 'boolean'],
            'background' => ['required', 'string', Rule::in($library)],
            'background_upload' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:6144', 'dimensions:min_width=1200,max_width=5000,max_height=5000'],
            'overlay_opacity' => ['required', 'integer', 'between:0,90'],
            'colors' => ['required', 'array:'.implode(',', array_keys(Hero::COLORS))],
            'buttons' => ['required', 'array', 'size:2'],
            'buttons.*.enabled' => ['required', 'boolean'],
            'buttons.*.label_ar' => ['nullable', 'required_if_accepted:buttons.*.enabled', 'string', 'max:40'],
            'buttons.*.label_en' => ['nullable', 'required_if_accepted:buttons.*.enabled', 'string', 'max:40'],
            'buttons.*.url' => ['nullable', 'required_if_accepted:buttons.*.enabled', 'string', 'max:300', $this->safeLink()],
            'buttons.*.style' => ['required', Rule::in(['primary', 'secondary'])],
            'buttons.*.new_tab' => ['required', 'boolean'],
            'buttons.*.action' => ['sometimes', Rule::in(['link', 'video'])],
            'buttons.*.video_url' => ['nullable', 'string', 'max:300', function (string $attribute, mixed $value, Closure $fail): void {
                $index = explode('.', $attribute)[1];
                if (($this->input("buttons.{$index}.action") ?? 'link') === 'video' && Hero::youtubeId((string) $value) === null) {
                    $fail(__('admin.hero.video_error'));
                }
            }],
            'scenes' => ['required', 'array', 'size:'.Hero::SCENES],
            'scenes.*.name' => ['required', 'string', 'max:60'],
            'scenes.*.enabled' => ['required', 'boolean'],
            'scenes.*.order' => ['required', 'integer', 'between:1,'.Hero::SCENES],
            'scenes.*.title_ar' => ['nullable', 'required_if_accepted:scenes.*.enabled', 'string', 'max:120'],
            'scenes.*.title_en' => ['nullable', 'required_if_accepted:scenes.*.enabled', 'string', 'max:120'],
            'scenes.*.description_ar' => ['nullable', 'string', 'max:300'],
            'scenes.*.description_en' => ['nullable', 'string', 'max:300'],
            'scenes.*.descent' => ['required', 'array:enabled,mobile,range,travel,blur'],
            'scenes.*.descent.enabled' => ['required', 'boolean'],
            'scenes.*.descent.mobile' => ['required', 'boolean'],
            'scenes.*.descent.range' => ['required', 'integer', 'between:40,150'],
            'scenes.*.descent.travel' => ['required', 'integer', 'between:50,200'],
            'scenes.*.descent.blur' => ['required', 'integer', 'between:0,12'],
            'scenes.*.elements' => ['required', 'array', 'size:'.Hero::ELEMENTS_PER_SCENE],
            'scenes.*.elements.*.asset' => ['nullable', 'string', Rule::in($library)],
            'scenes.*.elements.*.upload' => $foreground,
            'scenes.*.elements.*.x' => ['required', 'integer', 'between:0,100'],
            'scenes.*.elements.*.y' => ['required', 'integer', 'between:0,100'],
            'scenes.*.elements.*.w' => ['required', 'integer', 'between:5,100'],
            'scenes.*.elements.*.z' => ['required', 'integer', 'between:1,10'],
            'scenes.*.elements.*.mobile' => ['required', 'boolean'],
            'scenes.*.elements.*.float' => ['required', 'boolean'],
            'scenes.*.elements.*.enter' => ['required', Rule::in(array_keys(Hero::ENTRANCES))],
            'scenes.*.elements.*.delay' => ['required', 'integer', 'between:0,3000'],
            'scenes.*.elements.*.enter_distance' => ['required', 'integer', 'between:0,80'],
            'scenes.*.elements.*.enter_duration' => ['required', 'integer', 'between:200,2000'],
            'scenes.*.elements.*.anchor' => ['required', Rule::in(Hero::ANCHORS)],
            'scenes.*.elements.*.descend' => ['required', 'boolean'],
            'scenes.*.elements.*.scroll_drift' => ['required', 'integer', 'between:-300,300'],
            'scenes.*.elements.*.float_x' => ['required', 'integer', 'between:-20,20'],
            'scenes.*.elements.*.float_y' => ['required', 'integer', 'between:-20,20'],
            'scenes.*.elements.*.float_rotate' => ['required', 'numeric', 'between:-5,5'],
            'scenes.*.elements.*.float_seconds' => ['required', 'numeric', 'between:2,12'],
        ];
        foreach (['desktop', 'mobile'] as $screen) {
            foreach (['x', 'y'] as $axis) {
                $rules["bg_{$screen}_{$axis}"] = ['required', 'integer', 'between:0,100'];
            }
        }
        foreach (array_keys(Hero::COLORS) as $color) {
            $rules['colors.'.$color] = ['required', 'string', self::HEX];
        }

        return $rules;
    }

    /** A page on this site ("/about") or an https:// address; never javascript:, data: or //host. */
    private function safeLink(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || $value === '') {
                return;
            }
            $internal = preg_match('#^/(?![/\\\\])[^\s<>"\'\\\\]*$#D', $value) === 1;
            $external = str_starts_with($value, 'https://') && filter_var($value, FILTER_VALIDATE_URL) !== false && ! preg_match('/[\s<>"\']/', $value);
            if (! $internal && ! $external) {
                $fail(__('admin.hero.errors.link'));
            }
        };
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $attributes = [
            'duration' => __('admin.hero.fields.duration'),
            'background' => __('admin.hero.fields.background'),
            'background_upload' => __('admin.hero.fields.background_upload'),
            'logo_upload' => __('admin.hero.logo.image'),
            'overlay_opacity' => __('admin.hero.fields.overlay_opacity'),
        ];
        foreach (array_keys(Hero::COLORS) as $color) {
            $attributes['colors.'.$color] = __('admin.hero.colors.'.$color);
        }
        foreach (['enabled', 'scroll', 'width', 'target_width', 'trigger', 'blur'] as $field) {
            $attributes['logo.'.$field] = __('admin.hero.logo.'.$field);
        }
        foreach ([0, 1] as $index) {
            $button = __('admin.hero.button', ['number' => $index + 1]);
            foreach (['label_ar', 'label_en', 'url'] as $field) {
                $attributes["buttons.{$index}.{$field}"] = $button.' · '.__('admin.hero.fields.'.$field);
            }
        }
        for ($scene = 0; $scene < Hero::SCENES; $scene++) {
            $label = __('admin.hero.scene', ['number' => $scene + 1]);
            foreach (['name', 'title_ar', 'title_en', 'description_ar', 'description_en'] as $field) {
                $attributes["scenes.{$scene}.{$field}"] = $label.' · '.__('admin.hero.fields.'.$field);
            }
            for ($element = 0; $element < Hero::ELEMENTS_PER_SCENE; $element++) {
                $attributes["scenes.{$scene}.elements.{$element}.upload"] = $label.' · '.__('admin.hero.element', ['number' => $element + 1]);
            }
        }

        return $attributes;
    }
}
