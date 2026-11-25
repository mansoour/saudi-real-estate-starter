<?php

namespace App\Http\Requests\Admin;

use App\Branding\Styling;
use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStylingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permission::BrandingManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [];
        foreach (['light', 'dark'] as $mode) {
            $rules[$mode] = ['required', 'array:'.implode(',', array_keys(Styling::COLORS))];
            foreach (array_keys(Styling::COLORS) as $color) {
                $rules["{$mode}.{$color}"] = ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/D'];
            }
        }
        $rules['fonts'] = ['required', 'array:body,heading,arabic'];
        foreach (Styling::GOOGLE_FONTS as $role => $families) {
            $rules['fonts.'.$role] = ['required', 'string', Rule::in(['local', ...$families])];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $attributes = [];
        foreach (['light', 'dark'] as $mode) {
            foreach (array_keys(Styling::COLORS) as $color) {
                $attributes["{$mode}.{$color}"] = __('admin.styling.'.$mode).' ? '.__('admin.styling.colors.'.$color);
            }
        }
        foreach (array_keys(Styling::LOCAL_FONTS) as $role) {
            $attributes['fonts.'.$role] = __('admin.styling.'.$role);
        }

        return $attributes;
    }
}
