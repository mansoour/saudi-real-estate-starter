import { STEPS, type Answers, type StepName } from '@/api/onboarding';

/**
 * A visitor's onboarding answers, kept in sessionStorage so they survive the trip through
 * the sign-up pages and are imported into the new account. Only the non-identifying
 * preferences in `Answers` are stored (ADR-006). Storage may be unavailable (private mode,
 * blocked); every access is guarded and the app works without it.
 */
const KEY = 'saas.onboarding.guest.v1';

export interface GuestProgress {
    answers: Answers;
    step: StepName;
}

export function readGuestProgress(): GuestProgress | null {
    try {
        const raw = window.sessionStorage.getItem(KEY);

        if (!raw) return null;
        const progress = JSON.parse(raw) as GuestProgress;

        return { ...progress, step: STEPS.includes(progress.step) ? progress.step : 'goal' };
    } catch {
        return null;
    }
}

export function writeGuestProgress(progress: GuestProgress): void {
    try {
        window.sessionStorage.setItem(KEY, JSON.stringify(progress));
    } catch {
        // Not persisted; answers still work for this page view.
    }
}

export function clearGuestProgress(): void {
    try {
        window.sessionStorage.removeItem(KEY);
    } catch {
        // Nothing to clear.
    }
}
