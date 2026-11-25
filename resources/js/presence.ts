/**
 * Heartbeat: tells the server which page this tab is on while it is visible, for visit
 * statistics (how long a visit lasts, pages opened in the app) and, when they are on, the
 * admin live view and the forum's "online now". Runs when the page head marks it on
 * (<html data-live="1">).
 */
const EVERY_MS = 45_000;

export function csrfToken(): string {
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

export function pingPresence(path: string = window.location.pathname): void {
    if (document.documentElement.dataset.live !== '1' || document.visibilityState !== 'visible') {
        return;
    }

    void fetch('/live/ping', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        body: JSON.stringify({ path }),
        keepalive: true,
    }).catch(() => undefined);
}

export function startPresence(): void {
    if (document.documentElement.dataset.live !== '1') {
        return;
    }

    setInterval(() => pingPresence(), EVERY_MS);
    document.addEventListener('visibilitychange', () => pingPresence());
}
