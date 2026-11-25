<?php

namespace App\Onboarding;

use App\Billing\PlanPresenter;
use App\Exceptions\ApiException;
use App\Models\OnboardingState;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Saves onboarding answers step by step, brings in what a visitor answered before signing
 * up, and suggests a plan from the answers (a team gets the featured plan; one person the
 * default one). Nothing here decides what a member may use: plans do (App\Billing).
 */
class OnboardingService
{
    public function __construct(private readonly OnboardingSteps $steps) {}

    public function stateFor(User $user): OnboardingState
    {
        return $user->onboardingState()->firstOrCreate([], ['answers' => []]);
    }

    /**
     * @param  array<string, mixed>  $data  validated step data
     * @return array{state: OnboardingState, notices: list<string>}
     */
    public function saveStep(User $user, string $step, int $expectedRevision, array $data): array
    {
        return DB::transaction(function () use ($user, $step, $expectedRevision, $data) {
            $state = OnboardingState::query()->lockForUpdate()->findOrFail($this->stateFor($user)->id);

            if ($state->revision !== $expectedRevision) {
                throw ApiException::staleRevision($state->revision);
            }

            $state->answers = [...$state->answers, ...$this->steps->normalize($step, $data)];
            $state->current_step = $state->completed_at ? $state->current_step : $this->steps->next($step);
            $state->revision++;
            $state->save();

            return ['state' => $state, 'notices' => []];
        });
    }

    /**
     * Brings in answers a visitor gave before signing in. An account that already has its
     * own answers keeps them unless the member chose this device's answers (`replace`);
     * invalid steps are dropped, not trusted.
     *
     * @param  array<string, mixed>  $answers
     */
    public function importGuestAnswers(User $user, array $answers, bool $replace = false): OnboardingState
    {
        $state = $this->stateFor($user);

        if (! $replace && ($state->completed_at !== null || $state->answers !== [])) {
            return $state;
        }

        $state->answers = $this->sanitize($answers)['answers'];
        $state->current_step = $state->completed_at ? 'plan' : $this->firstUnanswered($state->answers);
        $state->revision++;
        $state->save();

        return $state;
    }

    /**
     * "Start over": every answer cleared and the survey back at its first step.
     */
    public function reset(User $user): OnboardingState
    {
        $state = $this->stateFor($user);
        $state->forceFill(['answers' => [], 'current_step' => 'welcome', 'completed_at' => null])->save();
        $state->increment('revision');

        return $state->refresh();
    }

    public function complete(User $user, int $expectedRevision): OnboardingState
    {
        $state = $this->stateFor($user);

        if ($state->revision !== $expectedRevision) {
            throw ApiException::staleRevision($state->revision);
        }

        $state->forceFill(['completed_at' => $state->completed_at ?? now(), 'current_step' => 'plan'])->save();
        $state->increment('revision');

        return $state->refresh();
    }

    /**
     * Validates free-form answers (guest previews and imports) step by step, keeping only
     * steps that pass.
     *
     * @param  array<string, mixed>  $answers
     * @return array{answers: array<string, mixed>, notices: list<string>}
     */
    public function sanitize(array $answers): array
    {
        $clean = [];

        foreach (OnboardingSteps::FIELDS as $step => $keys) {
            $data = array_intersect_key($answers, array_flip($keys));

            if ($data === [] || Validator::make($data, $this->steps->rules($step))->fails()) {
                continue;
            }

            $clean = [...$clean, ...$this->steps->normalize($step, $data)];
        }

        return ['answers' => $clean, 'notices' => []];
    }

    /**
     * The plan the answers point to: the featured plan for a team, the default plan for one
     * person (or when nothing fits). Null when no plan is public.
     *
     * @param  array<string, mixed>  $answers
     * @return array{code: string, name: string, price: string, is_free: bool}|null
     */
    public function suggestedPlan(array $answers): ?array
    {
        $team = in_array($answers['team_size'] ?? null, ['small', 'medium', 'large'], true);
        $plans = Plan::query()->where('is_public', true)->ordered()->get();
        $plan = ($team ? $plans->firstWhere('is_featured', true) : null) ?? Plan::default() ?? $plans->first();

        return $plan ? [
            'code' => (string) $plan->code,
            'name' => (string) $plan->localized('name'),
            'price' => PlanPresenter::price($plan),
            'is_free' => (bool) $plan->is_free,
        ] : null;
    }

    /**
     * @param  array<string, mixed>  $answers
     */
    private function firstUnanswered(array $answers): string
    {
        foreach (OnboardingSteps::ORDER as $step) {
            $keys = OnboardingSteps::FIELDS[$step];

            if ($keys !== [] && array_intersect_key($answers, array_flip($keys)) === []) {
                return $step;
            }
        }

        return 'plan';
    }
}
