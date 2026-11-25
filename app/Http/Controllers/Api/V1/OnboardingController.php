<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SaveOnboardingStepRequest;
use App\Http\Resources\OnboardingStateResource;
use App\Models\OnboardingState;
use App\Onboarding\OnboardingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Guided onboarding. Signed-in members autosave each step; visitors keep answers in
 * the app and use `preview` until they create an account, then `import` them.
 */
class OnboardingController extends Controller
{
    public function __construct(private readonly OnboardingService $onboarding) {}

    public function show(Request $request): JsonResponse
    {
        return $this->respond($this->onboarding->stateFor($request->user()));
    }

    public function saveStep(SaveOnboardingStepRequest $request, string $step): JsonResponse
    {
        $validated = $request->validated();
        $result = $this->onboarding->saveStep($request->user(), $step, (int) $validated['revision'], collect($validated)->except('revision')->all());

        return $this->respond($result['state'], $result['notices']);
    }

    public function import(Request $request): JsonResponse
    {
        $data = $request->validate(['answers' => ['required', 'array'], 'replace' => ['sometimes', 'boolean']]);

        return $this->respond($this->onboarding->importGuestAnswers($request->user(), $data['answers'], (bool) ($data['replace'] ?? false)));
    }

    public function reset(Request $request): JsonResponse
    {
        return $this->respond($this->onboarding->reset($request->user()));
    }

    public function complete(Request $request): JsonResponse
    {
        $revision = (int) $request->validate(['revision' => ['required', 'integer', 'min:1']])['revision'];

        return $this->respond($this->onboarding->complete($request->user(), $revision));
    }

    /**
     * The suggested plan for answers that are not saved (visitors). Nothing is stored.
     */
    public function preview(Request $request): JsonResponse
    {
        $answers = $request->validate(['answers' => ['present', 'array']])['answers'];
        $sanitized = $this->onboarding->sanitize($answers);

        return new JsonResponse(['data' => [
            'answers' => (object) $sanitized['answers'],
            'notices' => $sanitized['notices'],
            'suggested_plan' => $this->onboarding->suggestedPlan($sanitized['answers']),
        ]]);
    }

    /**
     * @param  list<string>  $notices
     */
    private function respond(OnboardingState $state, array $notices = []): JsonResponse
    {
        return (new OnboardingStateResource($state))
            ->additional(['meta' => ['notices' => $notices]])
            ->response()
            ->setStatusCode(200);
    }
}
