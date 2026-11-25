/**
 * Homepage hero scenes (resources/views/public/_hero.blade.php). Scene 1 is drawn active
 * by the server and animates from CSS alone, so with one enabled scene nothing rotates:
 * no timer, no controls. With several, scenes rotate every few seconds and pause while the
 * hero is hovered or focused, while the tab is hidden, while the hero is off screen or
 * scrolled part-way, and when the visitor presses pause. Visitors who ask for reduced
 * motion get no rotation; the scene buttons still work.
 *
 * HeroScroll moves a scene's figure (marked data-descend) down behind the next section, and
 * lets the other pictures (marked data-drift) drift, fade and blur, in step with the scroll.
 */
const reducedMotion = (): boolean => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
const isStacked = (): boolean => window.matchMedia?.('(max-width: 1023.98px)').matches ?? false;
const clamp = (value: number): number => Math.min(1, Math.max(0, value));

/** How long the outgoing text takes to leave before the next scene enters (ms). */
const LEAVE_MS = 320;

/** Without any action from the visitor, how long after the page has loaded the scenes start turning (ms). */
const INTRO_MS = 10000;

/** Below this much progress the hero counts as resting at the top. */
const REST_PROGRESS = 0.02;

/** The scroll range used to decide whether the hero is resting, in % of its height. */
const DEFAULT_RANGE = 75;

type Hold = 'hover' | 'focus' | 'hidden' | 'offscreen' | 'user' | 'scrolled' | 'intro';

interface DescendTarget {
    wrapper: HTMLElement;
    /** Sinks behind the next section, or drifts by `drift` px while fading out. */
    kind: 'descend' | 'drift';
    drift: number;
    /** Scroll distance for the full descent, in % of the hero height. */
    range: number;
    /** Descent depth, in % of the recommended depth. */
    travel: number;
    mobile: boolean;
    /** Blur at the end of the descent, in px; it grows with the descent. */
    blur: number;
    height: number;
}

/**
 * Links a figure's downward movement to the scroll position: progress runs from 0 when the
 * hero sits right under the sticky header to 1 after `range`% of the hero height has been
 * scrolled. Geometry is measured on load and resize, never per frame; each frame only
 * writes a transform on the figure's own scroll wrapper. Every scene's figure is kept at
 * its current position, so switching scenes mid-scroll never flashes the resting pose.
 */
export class HeroScroll {
    private readonly targets: DescendTarget[];
    private readonly cleanups: Array<() => void> = [];
    private start = 0;
    private heroHeight = 0;
    private stacked = false;
    private visible = true;
    private frame = 0;
    private resting = true;

    constructor(
        private readonly root: HTMLElement,
        private readonly onRestChange: (resting: boolean) => void = () => {},
        trackRest = false,
    ) {
        const motion = root.classList.contains('hero--animated') && !reducedMotion();
        this.targets = motion
            ? Array.from(root.querySelectorAll<HTMLElement>('[data-descend], [data-drift]')).map((wrapper) => {
                  const layer = wrapper.closest<HTMLElement>('[data-descent-range]');

                  return {
                      wrapper,
                      kind: wrapper.hasAttribute('data-descend') ? ('descend' as const) : ('drift' as const),
                      drift: Number(wrapper.dataset.drift) || 0,
                      range: Number(layer?.dataset.descentRange) || DEFAULT_RANGE,
                      travel: Number(layer?.dataset.descentTravel) || 100,
                      mobile: layer?.dataset.descentMobile === '1',
                      blur: Number(layer?.dataset.descentBlur) || 0,
                      height: 0,
                  };
              })
            : [];

        if (this.targets.length === 0 && !trackRest) {
            return;
        }

        const onScroll = (): void => this.request();
        const onResize = (): void => {
            this.measure();
            this.request();
        };
        window.addEventListener('scroll', onScroll, { passive: true });
        window.addEventListener('resize', onResize);
        window.addEventListener('load', onResize);
        this.cleanups.push(() => {
            window.removeEventListener('scroll', onScroll);
            window.removeEventListener('resize', onResize);
            window.removeEventListener('load', onResize);
        });
        // Fonts, notices closing or images loading move the hero without a window resize.
        if ('ResizeObserver' in window) {
            const resizes = new ResizeObserver(onResize);
            resizes.observe(document.body);
            this.cleanups.push(() => resizes.disconnect());
        }
        if ('IntersectionObserver' in window) {
            const visibility = new IntersectionObserver(([entry]) => {
                this.visible = entry?.isIntersecting ?? true;
                // One last update as the hero leaves, so the figure ends fully behind the next section.
                this.request(true);
            });
            visibility.observe(root);
            this.cleanups.push(() => visibility.disconnect());
        }

        this.measure();
        this.update();
    }

    get atRest(): boolean {
        return this.resting;
    }

    destroy(): void {
        cancelAnimationFrame(this.frame);
        this.cleanups.forEach((cleanup) => cleanup());
    }

    measure(): void {
        const header = document.querySelector<HTMLElement>('header');
        const headerOffset = header && getComputedStyle(header).position === 'sticky' ? header.offsetHeight : 0;
        this.start = Math.max(0, this.root.getBoundingClientRect().top + window.scrollY - headerOffset);
        this.heroHeight = this.root.offsetHeight;
        this.stacked = isStacked();
        // The sinking figure is cut off at the next section's real bottom edge (borders and any
        // margin between the sections included), so it never shows below that section.
        const next = this.root.nextElementSibling as HTMLElement | null;
        const below = next ? Math.max(0, next.getBoundingClientRect().bottom - this.root.getBoundingClientRect().bottom) : 0;
        this.root.style.setProperty('--hero-next-height', `${Math.floor(below)}px`);
        this.targets.forEach((target) => {
            target.height = target.wrapper.offsetHeight;
        });
    }

    progress(range = DEFAULT_RANGE): number {
        const distance = (this.heroHeight * range) / 100;

        return distance > 0 ? clamp((window.scrollY - this.start) / distance) : 0;
    }

    /**
     * The figure sinks a little further than the scroll range, so on screen it visibly moves
     * down toward the section edge instead of only rising more slowly than the page.
     */
    offset(target: DescendTarget): number {
        if (this.stacked && !target.mobile) {
            return 0;
        }
        const range = (this.heroHeight * target.range) / 100;
        const depth = Math.max(target.height, range * 1.2) * (target.travel / 100);

        return this.progress(target.range) * depth;
    }

    update(): void {
        this.frame = 0;
        for (const target of this.targets) {
            if (target.kind === 'drift') {
                this.drift(target);
                continue;
            }
            const offset = this.offset(target);
            target.wrapper.style.transform = offset > 0 ? `translate3d(0, ${offset.toFixed(1)}px, 0)` : '';
            // The figure softens as it sinks and sharpens again on the way back up.
            const blur = offset > 0 ? this.progress(target.range) * target.blur : 0;
            target.wrapper.style.filter = blur >= 0.1 ? `blur(${blur.toFixed(1)}px)` : '';
        }
        const resting = this.progress() < REST_PROGRESS;
        if (resting !== this.resting) {
            this.resting = resting;
            this.onRestChange(resting);
        }
    }

    /** A floating picture drifts (usually up), fades out and blurs as the hero scrolls away. */
    private drift(target: DescendTarget): void {
        const progress = this.progress(target.range);
        const style = target.wrapper.style;
        if (progress <= 0) {
            style.transform = '';
            style.opacity = '';
            style.filter = '';

            return;
        }
        style.transform = `translate3d(0, ${(progress * target.drift).toFixed(1)}px, 0)`;
        style.opacity = (1 - 0.9 * progress).toFixed(3);
        const blur = progress * target.blur;
        style.filter = blur >= 0.1 ? `blur(${blur.toFixed(1)}px)` : '';
    }

    private request(force = false): void {
        if ((!this.visible && !force) || this.frame) {
            return;
        }
        this.frame = requestAnimationFrame(() => this.update());
    }
}

export class HeroCarousel {
    private readonly copies: HTMLElement[];
    /** Each scene's picture layers (its illustration area and its floor). */
    private readonly arts: HTMLElement[][];
    private readonly dots: HTMLButtonElement[];
    private readonly toggle: HTMLButtonElement | null;
    private readonly live: HTMLElement | null;
    private readonly duration: number;
    private readonly animated: boolean;
    private readonly autoplay: boolean;
    private readonly holds = new Set<Hold>();
    readonly scroll: HeroScroll;
    private index = 0;
    private timer: ReturnType<typeof setTimeout> | undefined;
    /** Ends the first scene's hold (the visitor acted); set once rotation is possible. */
    private endIntro: () => void = () => undefined;
    private switching: { timer: ReturnType<typeof setTimeout>; finish: () => void } | undefined;

    constructor(private readonly root: HTMLElement) {
        this.copies = Array.from(root.querySelectorAll<HTMLElement>('.hero-copy[data-hero-scene]'));
        this.arts = this.copies.map((_, scene) => Array.from(root.querySelectorAll<HTMLElement>(`.hero-art[data-hero-scene="${scene}"]`)));
        this.dots = Array.from(root.querySelectorAll<HTMLButtonElement>('[data-hero-select]'));
        this.toggle = root.querySelector<HTMLButtonElement>('[data-hero-toggle]');
        this.live = root.querySelector<HTMLElement>('[data-hero-live]');
        this.duration = Number(root.dataset.duration) || 7000;
        this.animated = root.classList.contains('hero--animated') && !reducedMotion();
        this.autoplay = root.dataset.autoplay === '1' && !reducedMotion() && this.copies.length > 1;
        // Rotation waits while the visitor has scrolled into the hero, and resumes at the top.
        this.scroll = new HeroScroll(root, (resting) => this.hold('scrolled', !resting), this.autoplay);
        if (!this.scroll.atRest) {
            this.holds.add('scrolled');
        }

        if (this.copies.length < 2) {
            return;
        }

        this.dots.forEach((dot) => dot.addEventListener('click', () => this.show(Number(dot.dataset.heroSelect), true)));

        if (!this.autoplay) {
            this.toggle?.setAttribute('hidden', '');

            return;
        }

        this.toggle?.addEventListener('click', () => this.setPaused(!this.holds.has('user')));
        root.addEventListener('mouseenter', () => this.hold('hover', true));
        root.addEventListener('mouseleave', () => this.hold('hover', false));
        root.addEventListener('focusin', () => this.hold('focus', true));
        root.addEventListener('focusout', (event) => {
            if (!root.contains(event.relatedTarget as Node | null)) {
                this.hold('focus', false);
            }
        });
        document.addEventListener('visibilitychange', () => this.hold('hidden', document.hidden));
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(([entry]) => entry && this.hold('offscreen', !entry.isIntersecting), { threshold: 0.2 }).observe(root);
        }

        // The first scene stays until the visitor does something on the page, or ten seconds after
        // it has loaded: nothing changes or competes while the page loads. The next scene's pictures
        // start loading then, a whole scene ahead of being shown.
        this.holds.add('intro');
        const signals = ['pointerdown', 'pointermove', 'keydown', 'touchstart', 'scroll'] as const;
        const begin = (): void => {
            if (!this.holds.has('intro')) {
                return;
            }
            signals.forEach((signal) => window.removeEventListener(signal, begin));
            this.preload(1);
            this.hold('intro', false);
        };
        signals.forEach((signal) => window.addEventListener(signal, begin, { passive: true }));
        this.endIntro = begin;
        const later = (): void => {
            setTimeout(begin, INTRO_MS);
        };
        if (document.readyState === 'complete') {
            later();
        } else {
            window.addEventListener('load', later, { once: true });
        }
        this.schedule();
    }

    get current(): number {
        return this.index;
    }

    get running(): boolean {
        return this.timer !== undefined;
    }

    /** Shows one scene. A manual choice restarts the countdown and is announced once. */
    show(next: number, manual = false): void {
        if (next < 0 || next >= this.copies.length) {
            return;
        }
        this.live?.setAttribute('aria-live', manual ? 'polite' : 'off');

        if (manual) {
            this.endIntro();
        }

        if (next !== this.index) {
            this.switching?.finish();
            const previous = this.index;
            this.index = next;
            this.preload(next);
            this.dots.forEach((dot, i) => dot.setAttribute('aria-current', String(i === next)));

            this.setState(previous, 'leaving');
            const finish = (): void => {
                clearTimeout(this.switching?.timer);
                this.switching = undefined;
                this.setState(previous, 'hidden');
                this.setState(next, 'active');
                this.preload((next + 1) % this.copies.length);
            };
            if (this.animated) {
                this.switching = { timer: setTimeout(finish, LEAVE_MS), finish };
            } else {
                finish();
            }
        }

        this.schedule();
    }

    setPaused(paused: boolean): void {
        if (this.toggle) {
            this.toggle.setAttribute('aria-label', (paused ? this.toggle.dataset.labelPlay : this.toggle.dataset.labelPause) ?? '');
            this.toggle.querySelector('[data-hero-icon="pause"]')?.toggleAttribute('hidden', paused);
            this.toggle.querySelector('[data-hero-icon="play"]')?.toggleAttribute('hidden', !paused);
        }
        this.hold('user', paused);
    }

    private hold(reason: Hold, on: boolean): void {
        if (on) {
            this.holds.add(reason);
        } else {
            this.holds.delete(reason);
        }
        this.schedule();
    }

    /** Starts a full countdown again; scenes missed while paused are never skipped through. */
    private schedule(): void {
        clearTimeout(this.timer);
        this.timer = undefined;
        if (!this.autoplay || this.holds.size > 0) {
            return;
        }
        this.timer = setTimeout(() => {
            this.timer = undefined;
            this.show((this.index + 1) % this.copies.length);
        }, this.duration);
    }

    private setState(scene: number, state: 'active' | 'leaving' | 'hidden'): void {
        for (const element of [this.copies[scene], ...(this.arts[scene] ?? [])]) {
            if (!element) {
                continue;
            }
            element.classList.toggle('is-active', state === 'active');
            element.classList.toggle('is-leaving', state === 'leaving');
        }
        if (state === 'active') {
            this.copies[scene]?.removeAttribute('aria-hidden');
        } else {
            this.copies[scene]?.setAttribute('aria-hidden', 'true');
        }
    }

    /** Pictures of later scenes load just before they are needed. */
    private preload(scene: number): void {
        this.arts[scene]?.forEach((layer) => layer.querySelectorAll<HTMLImageElement>('img[data-src]').forEach((image) => {
            // The width choices first, so the browser fetches only the size it needs.
            if (image.dataset.srcset) {
                image.srcset = image.dataset.srcset;
                image.removeAttribute('data-srcset');
            }
            image.src = image.dataset.src ?? '';
            image.removeAttribute('data-src');
        }));
    }
}

export function startHero(): void {
    document.querySelectorAll<HTMLElement>('[data-hero]').forEach((root) => new HeroCarousel(root));
}
