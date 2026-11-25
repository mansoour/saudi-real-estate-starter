<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Onboarding\GettingStarted;
use App\Onboarding\OnboardingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The member app's home page: where onboarding stands, the getting-started checklist and a
 * count of the member's tasks. The plan and its allowances come from /me.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, OnboardingService $onboarding, GettingStarted $gettingStarted): JsonResponse
    {
        $user = $request->user();
        $state = $onboarding->stateFor($user);
        $tasks = Task::query()->where('user_id', $user->id);

        return new JsonResponse(['data' => [
            'onboarding' => [
                'completed' => $state->completed_at !== null,
                'current_step' => $state->current_step,
                'suggested_plan' => $onboarding->suggestedPlan($state->answers),
            ],
            'getting_started' => $gettingStarted->for($user),
            'tasks' => [
                'open' => (clone $tasks)->whereNull('completed_at')->count(),
                'done' => (clone $tasks)->whereNotNull('completed_at')->count(),
            ],
        ]]);
    }
}
