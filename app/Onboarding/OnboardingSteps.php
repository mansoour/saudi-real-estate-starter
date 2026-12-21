<?php

namespace App\Onboarding;

use Illuminate\Validation\Rule;

/**
 * The guided onboarding survey: one short question per step, ending with a summary of the answers.
 * Answers are preferences only (why they came, their role, team size, what they want to
 * hear about), never identity data. Change the steps here and in the Vue app's
 * OnboardingPage; the stored answers are a plain JSON object, so no migration is needed.
 */
class OnboardingSteps
{
    public const ORDER = ['welcome', 'goal', 'role', 'team', 'preferences', 'plan'];

    public const GOALS = ['organize', 'collaborate', 'automate', 'learn', 'other'];

    public const ROLES = ['founder', 'manager', 'individual', 'student', 'other'];

    public const TEAM_SIZES = ['solo', 'small', 'medium', 'large'];

    /** Where they heard about the site (optional). */
    public const SOURCES = ['search', 'social', 'friend', 'event', 'other'];

    /**
     * Answer keys each step owns.
     *
     * @var array<string, list<string>>
     */
    public const FIELDS = [
        'welcome' => [],
        'goal' => ['goal'],
        'role' => ['role'],
        'team' => ['team_size'],
        'preferences' => ['product_updates', 'heard_from'],
        'plan' => [],
    ];

    public function exists(string $step): bool
    {
        return in_array($step, self::ORDER, true);
    }

    public function next(string $step): string
    {
        $index = array_search($step, self::ORDER, true);

        return self::ORDER[min(((int) $index) + 1, count(self::ORDER) - 1)];
    }

    /**
     * Validation rules for one step's answers.
     *
     * @return array<string, mixed>
     */
    public function rules(string $step): array
    {
        return match ($step) {
            'goal' => ['goal' => ['required', Rule::in(self::GOALS)]],
            'role' => ['role' => ['required', Rule::in(self::ROLES)]],
            'team' => ['team_size' => ['required', Rule::in(self::TEAM_SIZES)]],
            'preferences' => [
                'product_updates' => ['sometimes', 'nullable', 'boolean'],
                'heard_from' => ['nullable', Rule::in(self::SOURCES)],
            ],
            default => [],
        };
    }

    /**
     * Keeps only the step's own keys, with consistent types.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function normalize(string $step, array $data): array
    {
        $clean = [];

        foreach (self::FIELDS[$step] as $key) {
            $value = $data[$key] ?? null;

            $clean[$key] = match ($key) {
                'product_updates' => (bool) $value,
                default => $value === '' ? null : $value,
            };
        }

        return $clean;
    }
}
