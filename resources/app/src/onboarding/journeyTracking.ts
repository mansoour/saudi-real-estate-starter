import type { Answers, StepName } from '@/api/onboarding';
import { csrfToken } from '../../../js/presence';

/**
 * Tells the server which step of the start journey this visitor reached, with the answers so
 * far, for the site's own visit statistics (Admin → Visits → Start journey). Never blocks or
 * fails the journey.
 */
export function trackJourneyStep(step: StepName, answers: Answers): void {
    void fetch('/live/journey', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        body: JSON.stringify({ step, answers: { ...answers } }),
        keepalive: true,
    }).catch(() => undefined);
}
