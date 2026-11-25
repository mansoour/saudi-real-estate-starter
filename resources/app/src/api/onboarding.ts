import type { ApiClient } from './client';
import type { SuggestedPlan } from './dashboard';

/**
 * The onboarding survey's steps, in order (App\Onboarding\OnboardingSteps on the server). Change
 * them in both places; the answers are a plain JSON object, so no migration is needed.
 */
export type StepName = 'welcome' | 'goal' | 'role' | 'team' | 'preferences' | 'plan';

export const STEPS: StepName[] = ['welcome', 'goal', 'role', 'team', 'preferences', 'plan'];

export const GOALS = ['organize', 'collaborate', 'automate', 'learn', 'other'] as const;
export const ROLES = ['founder', 'manager', 'individual', 'student', 'other'] as const;
export const TEAM_SIZES = ['solo', 'small', 'medium', 'large'] as const;
export const SOURCES = ['search', 'social', 'friend', 'event', 'other'] as const;

/** Preferences only, never identity data (ADR-006). */
export interface Answers {
    goal?: (typeof GOALS)[number] | null;
    role?: (typeof ROLES)[number] | null;
    team_size?: (typeof TEAM_SIZES)[number] | null;
    product_updates?: boolean;
    heard_from?: (typeof SOURCES)[number] | null;
}

export const STEP_FIELDS: Record<StepName, (keyof Answers)[]> = {
    welcome: [],
    goal: ['goal'],
    role: ['role'],
    team: ['team_size'],
    preferences: ['product_updates', 'heard_from'],
    plan: [],
};

export interface OnboardingState {
    answers: Answers;
    current_step: StepName;
    completed: boolean;
    revision: number;
    steps: StepName[];
}

export const onboardingApi = (api: ApiClient) => ({
    show: () => api.get<{ data: OnboardingState; meta: { notices: string[] } }>('/onboarding'),
    saveStep: (step: StepName, revision: number, data: Partial<Answers>) =>
        api.put<{ data: OnboardingState; meta: { notices: string[] } }>(`/onboarding/steps/${step}`, { revision, ...data }),
    /** `replace`: the member chose this device's answers over the ones saved on the account. */
    importGuest: (answers: Answers, replace = false) => api.post<{ data: OnboardingState }>('/onboarding/import', { answers, replace }),
    /** "Start over": clears every answer. */
    reset: () => api.post<{ data: OnboardingState }>('/onboarding/reset', {}),
    complete: (revision: number) => api.post<{ data: OnboardingState }>('/onboarding/complete', { revision }),
    preview: (answers: Answers) => api.post<{ data: { answers: Answers; notices: string[]; suggested_plan: SuggestedPlan | null } }>('/onboarding/preview', { answers }),
});

export function pick(answers: Answers, step: StepName): Partial<Answers> {
    return Object.fromEntries(STEP_FIELDS[step].map((key) => [key, answers[key] ?? null])) as Partial<Answers>;
}
