<?php

namespace App\Http\Resources;

use App\Models\OnboardingState;
use App\Onboarding\OnboardingSteps;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OnboardingState */
class OnboardingStateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'answers' => (object) $this->answers,
            'current_step' => $this->current_step,
            'completed' => $this->completed_at !== null,
            'revision' => $this->revision,
            'steps' => OnboardingSteps::ORDER,
        ];
    }
}
