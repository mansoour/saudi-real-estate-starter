const sectionSelector = 'section, article, .public-page-heading, .public-heading-layout > div:first-child, .public-surface-card, .app-panel, .dash-card, [class~="rounded-2xl"], [class~="rounded-3xl"]';
const excludedSelector = '[data-scroll-reveal="off"], [role="dialog"], dialog, [aria-live], [role="alert"], [role="status"], [data-logo-hero], .hero, [data-hero], .home-hero';

/** Whether any part of the element is in the window now (a hidden element has no size and is not). */
function onScreen(target: HTMLElement): boolean {
    const box = target.getBoundingClientRect();
    return (box.width > 0 || box.height > 0) && box.bottom > 0 && box.top < window.innerHeight;
}

/** Shared by Blade and Vue; content is only prepared for reveals after the observer is ready. */
export function startSectionMotion(root: Document | HTMLElement = document): () => void {
    const media = window.matchMedia?.('(prefers-reduced-motion: reduce)');
    if (media?.matches || !('IntersectionObserver' in window)) return () => {};

    const seen = new WeakSet<Element>();
    const pending = new Set<HTMLElement>();
    const animations = new Map<HTMLElement, Animation>();
    let stopped = false;
    let queued = false;
    let observer: IntersectionObserver;

    try {
        observer = new IntersectionObserver((entries) => {
            let stagger = 0;
            for (const entry of entries) {
                if (!entry.isIntersecting) continue;
                const target = entry.target as HTMLElement;
                if (!pending.has(target)) continue;
                observer.unobserve(target);
                pending.delete(target);
                target.classList.remove('scroll-reveal-pending');
                if (target.hasAttribute('data-reveal')) {
                    target.classList.add('is-revealed');
                } else if (!media?.matches && typeof target.animate === 'function') {
                    const animation = target.animate([
                        { opacity: 0, translate: '0 36px' },
                        { opacity: 1, translate: '0 0' },
                    ], { duration: 950, delay: Math.min(stagger++ * 120, 360), fill: 'backwards', easing: 'cubic-bezier(0.2, 0.65, 0.3, 1)' });
                    animations.set(target, animation);
                    animation.onfinish = () => animations.delete(target);
                }
            }
        }, { rootMargin: `0px 0px -${Math.round(Math.min(160, window.innerHeight * 0.18))}px 0px`, threshold: 0 });
    } catch {
        return () => {};
    }

    const scan = (): void => {
        queued = false;
        if (stopped) return;
        for (const target of pending) {
            if (!target.isConnected) {
                observer.unobserve(target);
                pending.delete(target);
                target.classList.remove('scroll-reveal-pending');
            }
        }
        const explicit = Array.from(root.querySelectorAll<HTMLElement>('[data-reveal]'));
        const automatic = Array.from(root.querySelectorAll<HTMLElement>('[data-scroll-page]')).flatMap(page => {
            const candidates = Array.from(page.querySelectorAll<HTMLElement>(sectionSelector)).filter(target => {
                if (target.closest(excludedSelector) || target.closest('[data-reveal]')) return false;
                if (target.matches('button, input, select, textarea, label, nav, aside')) return false;
                return target.matches('section, article, .public-page-heading, .public-heading-layout > div:first-child, .public-surface-card, .app-panel, .dash-card')
                    || target.querySelector('h1, h2, h3, h4') !== null;
            });
            // Animate content panels, not the page wrapper as well as every panel inside it.
            return candidates.filter(target => !candidates.some(other => other !== target && target.contains(other))
                && !target.querySelector('[data-reveal]'));
        });
        const found = [...new Set([...explicit, ...automatic])].filter(target => !seen.has(target));
        // Every position is read before any class changes: reading after each change would make
        // the browser lay the whole page out again for every element.
        const visible = found.map(onScreen);
        found.forEach((target, index) => {
            seen.add(target);
            // Already on screen when found (the page as it opens): shown as it is, never hidden
            // and faded in again. Only what is still below the fold waits for its scroll.
            if (visible[index]) {
                if (target.hasAttribute('data-reveal')) target.classList.add('is-revealed');
                return;
            }
            pending.add(target);
            observer.observe(target);
            if (!target.hasAttribute('data-reveal') && typeof target.animate === 'function') {
                target.classList.add('scroll-reveal-pending');
            }
        });
        if (explicit.length) document.documentElement.classList.add('js-motion');
    };

    const mutations = new MutationObserver(records => {
        const changedElements = records.some(record => [...record.addedNodes, ...record.removedNodes].some(node => node.nodeType === Node.ELEMENT_NODE));
        if (changedElements && !queued && !stopped) {
            queued = true;
            queueMicrotask(scan);
        }
    });
    const revealFocused = (event: Event): void => {
        if (!(event.target instanceof Element)) return;
        for (const target of pending) {
            if (target.contains(event.target)) {
                target.classList.add('is-revealed');
                target.classList.remove('scroll-reveal-pending');
                observer.unobserve(target);
                pending.delete(target);
            }
        }
        for (const [target, animation] of animations) {
            if (target.contains(event.target)) {
                animation.cancel();
                animations.delete(target);
            }
        }
    };
    const stop = (): void => {
        stopped = true;
        observer.disconnect();
        mutations.disconnect();
        pending.forEach(target => {
            target.classList.add('is-revealed');
            target.classList.remove('scroll-reveal-pending');
        });
        pending.clear();
        animations.forEach(animation => animation.cancel());
        animations.clear();
        root.removeEventListener('focusin', revealFocused);
        media?.removeEventListener?.('change', preferenceChanged);
    };
    const preferenceChanged = (): void => { if (media?.matches) stop(); };

    scan();
    mutations.observe(root, { childList: true, subtree: true });
    root.addEventListener('focusin', revealFocused);
    media?.addEventListener?.('change', preferenceChanged);
    return stop;
}
