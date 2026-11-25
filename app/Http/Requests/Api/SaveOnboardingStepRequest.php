<?php

namespace App\Http\Requests\Api;

use App\Onboarding\OnboardingSteps;
use Illuminate\Foundation\Http\FormRequest;

class SaveOnboardingStepRequest extends FormRequest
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
            'revision' => ['required', 'integer', 'min:1'],
            ...app(OnboardingSteps::class)->rules((string) $this->route('step')),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return collect(OnboardingSteps::FIELDS)->flatten()
            ->mapWithKeys(fn (string $key) => [$key => __("app.onboarding.attributes.{$key}")])
            ->all();
    }
}
