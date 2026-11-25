/**
 * Administration's loader: a bar along the top as soon as a page is asked for (a link followed,
 * a form sent, an AI task started), a "Loading…" badge when it takes longer than a moment, and a
 * spinner on the button that sent the form. Pages with [data-page-loader] only. A link that only
 * downloads a file leaves the page where it is, so the loader goes away by itself after a while.
 */
const BADGE_AFTER_MS = 500;
const LINK_GIVE_UP_MS = 15_000;
const FORM_GIVE_UP_MS = 120_000;
const SPINNER = '<svg class="page-loader-spinner h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>';

export function startPageLoader(): void {
    const loader = document.querySelector<HTMLElement>('[data-page-loader]');
    if (!loader) {
        return;
    }
    const badge = loader.querySelector<HTMLElement>('[data-page-loader-badge]');
    let timers: number[] = [];
    let busyButton: HTMLButtonElement | null = null;

    function hide(): void {
        timers.forEach((timer) => window.clearTimeout(timer));
        timers = [];
        loader!.classList.add('hidden');
        badge?.classList.add('hidden');
        document.documentElement.removeAttribute('aria-busy');
        if (busyButton) {
            busyButton.disabled = false;
            busyButton.removeAttribute('aria-busy');
            busyButton.querySelector('.page-loader-spinner')?.remove();
            busyButton = null;
        }
    }

    function show(giveUpAfter: number): void {
        hide();
        loader!.classList.remove('hidden');
        document.documentElement.setAttribute('aria-busy', 'true');
        timers.push(window.setTimeout(() => badge?.classList.remove('hidden'), BADGE_AFTER_MS));
        timers.push(window.setTimeout(hide, giveUpAfter));
    }

    document.addEventListener('click', (event) => {
        const link = (event.target as Element | null)?.closest?.('a');
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        if ((link.target && link.target !== '_self') || link.hasAttribute('download') || link.hasAttribute('data-no-loader')) {
            return;
        }
        const url = new URL(link.href, window.location.href);
        const samePage = url.pathname === window.location.pathname && url.search === window.location.search;
        if (url.origin !== window.location.origin || (samePage && url.hash !== '') || !/^https?:$/.test(url.protocol)) {
            return;
        }
        show(LINK_GIVE_UP_MS);
    });

    document.addEventListener('submit', (event) => {
        const form = event.target as HTMLFormElement;
        if (event.defaultPrevented || form.target === '_blank' || form.hasAttribute('data-no-loader')) {
            return;
        }
        show(FORM_GIVE_UP_MS);
        const button = (event as SubmitEvent).submitter;
        // A button with its own spinner (AI tasks in the Studio, the blog…) keeps it; others get one.
        if (button instanceof HTMLButtonElement && !button.querySelector('.animate-spin')) {
            busyButton = button;
            button.setAttribute('aria-busy', 'true');
            button.insertAdjacentHTML('afterbegin', SPINNER);
            // After the form has taken the button's value, so it is still sent.
            window.setTimeout(() => {
                button.disabled = true;
            });
        }
    });

    // Back to a page kept by the browser: nothing is loading any more.
    window.addEventListener('pageshow', (event) => event.persisted && hide());
}
