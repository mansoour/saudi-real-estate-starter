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
            if (running) {
                running.onfinish = null;
                running.cancel();
                running = null;
            }
            if (reduced() || typeof content.animate !== 'function') {
                details.open = open;
                return;
            }
            if (!open && details.open) {
                running = content.animate([{ height: `${content.offsetHeight}px`, opacity: 1 }, { height: '0px', opacity: 0 }], { duration: 200, easing: 'ease-in' });
                running.onfinish = () => { details.open = false; running = null; };
            } else if (open) {
                details.open = true;
                running = content.animate([{ height: '0px', opacity: 0 }, { height: `${content.offsetHeight}px`, opacity: 1 }], { duration: 250, easing: 'ease-out' });
                running.onfinish = () => { running = null; };
            }
        };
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
