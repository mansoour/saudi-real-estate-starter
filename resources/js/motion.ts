/**
 * Gentle motion for Blade pages: sections marked [data-reveal] fade up when they scroll
 * into view, and <details data-animate> (questions, menus) open and close smoothly.
 * Nothing moves for visitors who ask for reduced motion.
 */
import { startSectionMotion } from './section-motion';

const reduced = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

function reveal(): void {
    startSectionMotion();
}

function animateDetails(): void {
    const controls = new Map<HTMLDetailsElement, { setOpen: (open: boolean) => void; isOpen: () => boolean }>();
    document.querySelectorAll<HTMLDetailsElement>('details[data-animate]').forEach((details) => {
        const summary = details.querySelector('summary');
        const content = summary?.nextElementSibling as HTMLElement | null;

        if (!summary || !content) {
            return;
        }

        let running: Animation | null = null;
        let desiredOpen = details.open;
        const group = details.closest('[data-accordion]');
        // Native grouping remains available without JS; JS coordinates animated peer closing.
        if (group) details.removeAttribute('name');

        const setOpen = (open: boolean): void => {
            desiredOpen = open;
            // The open look (toggle, background) follows the click at once, in both directions.
            details.dataset.open = open ? 'true' : 'false';
            const from = running ? content.offsetHeight : null;
            if (running) {
                running.onfinish = null;
                running.cancel();
                running = null;
            }
            if (reduced() || typeof content.animate !== 'function') {
                details.open = open;
                return;
            }
            content.style.overflow = 'hidden';
            const done = (): void => { content.style.overflow = ''; running = null; };
            if (!open && details.open) {
                running = content.animate([{ height: `${from ?? content.offsetHeight}px`, opacity: 1 }, { height: '0px', opacity: 0 }], { duration: 280, easing: 'cubic-bezier(.4, 0, .2, 1)' });
                running.onfinish = () => { details.open = false; done(); };
            } else if (open) {
                details.open = true;
                running = content.animate([{ height: `${from ?? 0}px`, opacity: from === null ? 0 : 1 }, { height: `${content.scrollHeight}px`, opacity: 1 }], { duration: 320, easing: 'cubic-bezier(.4, 0, .2, 1)' });
                running.onfinish = done;
            } else {
                done();
            }
        };
        details.dataset.open = details.open ? 'true' : 'false';
        controls.set(details, { setOpen, isOpen: () => desiredOpen });
        summary.addEventListener('click', (event) => {
            event.preventDefault();
            const open = !desiredOpen;
            if (open && group) {
                group.querySelectorAll<HTMLDetailsElement>('details[data-animate]').forEach(peer => {
                    const control = controls.get(peer);
                    if (peer !== details && control?.isOpen()) control.setOpen(false);
                });
            }
            setOpen(open);
        });
    });
}

export function startMotion(): void {
    reveal();
    animateDetails();
}
