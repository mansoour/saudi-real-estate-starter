import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { HeroCarousel } from '../../js/hero';

/** The markup resources/views/public/_hero.blade.php renders, reduced to what the script reads. */
function mountHero(scenes: number, { autoplay = true, animated = true } = {}): HTMLElement {
    const copies = Array.from({ length: scenes }, (_, i) => `<div class="hero-copy${i === 0 ? ' is-active' : ''}" data-hero-scene="${i}" ${i ? 'aria-hidden="true"' : ''}><h2>Scene ${i + 1}</h2></div>`).join('');
    const arts = Array.from({ length: scenes }, (_, i) => `<div class="hero-art${i === 0 ? ' is-active' : ''}" data-hero-scene="${i}"><img ${i === 0 ? 'src' : 'data-src'}="/scene-${i + 1}.webp" alt=""></div>`).join('');
    const dots = scenes > 1 ? Array.from({ length: scenes }, (_, i) => `<button data-hero-select="${i}" aria-current="${i === 0}"></button>`).join('') : '';
    const toggle = scenes > 1 ? '<button data-hero-toggle data-label-pause="Pause" data-label-play="Play"><span data-hero-icon="pause"></span><span data-hero-icon="play" hidden></span></button>' : '';
    document.body.innerHTML = `<section class="hero${animated ? ' hero--animated' : ''}" data-hero data-autoplay="${autoplay ? 1 : 0}" data-duration="7000">
        <div class="hero-copies" data-hero-live aria-live="off">${copies}</div>${dots}${toggle}<div class="hero-stage">${arts}</div></section>`;

    return document.querySelector<HTMLElement>('[data-hero]')!;
}

const active = (root: HTMLElement): number => Number(root.querySelector<HTMLElement>('.hero-copy.is-active')?.dataset.heroScene);

function mockMotion(reduce: boolean): void {
    window.matchMedia = vi.fn().mockReturnValue({ matches: reduce, addEventListener: vi.fn(), removeEventListener: vi.fn() });
}

describe('Homepage hero scenes', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        mockMotion(false);
    });
    afterEach(() => vi.useRealTimers());

    it('creates no timer and changes nothing when only scene 1 is enabled', () => {
        const root = mountHero(1);
        const carousel = new HeroCarousel(root);

        expect(carousel.running).toBe(false);
        vi.advanceTimersByTime(30_000);
        expect(active(root)).toBe(0);
    });

    it('keeps the first scene until the visitor acts, then rotates every seven seconds, loading each next scene a scene ahead', () => {
        const root = mountHero(3);
        const carousel = new HeroCarousel(root);
        const next = root.querySelector<HTMLImageElement>('.hero-art[data-hero-scene="1"] img')!;
        const last = root.querySelector<HTMLImageElement>('.hero-art[data-hero-scene="2"] img')!;

        // While the page settles nothing changes and nothing else loads.
        vi.advanceTimersByTime(9000);
        expect(carousel.current).toBe(0);
        expect(next.hasAttribute('src')).toBe(false);

        window.dispatchEvent(new Event('pointerdown'));
        expect(next.getAttribute('src')).toBe('/scene-2.webp');
        expect(last.hasAttribute('src')).toBe(false);

        vi.advanceTimersByTime(7000);
        expect(root.querySelector('.hero-copy[data-hero-scene="0"]')!.classList.contains('is-leaving')).toBe(true);
        vi.advanceTimersByTime(320);
        expect(carousel.current).toBe(1);
        expect(active(root)).toBe(1);
        expect(root.querySelector('.hero-copy[data-hero-scene="0"]')!.getAttribute('aria-hidden')).toBe('true');
        expect(root.querySelector('.hero-copy[data-hero-scene="1"]')!.hasAttribute('aria-hidden')).toBe(false);
        expect(last.getAttribute('src')).toBe('/scene-3.webp');
        // Automatic changes are not announced.
        expect(root.querySelector('[data-hero-live]')!.getAttribute('aria-live')).toBe('off');
    });

    it('starts turning by itself ten seconds after the page has loaded', () => {
        const root = mountHero(2);
        const carousel = new HeroCarousel(root);

        vi.advanceTimersByTime(10_000);
        expect(carousel.running).toBe(true);
        vi.advanceTimersByTime(7000 + 320);
        expect(carousel.current).toBe(1);
    });

    it('restarts the countdown after a manual choice and announces it once', () => {
        const root = mountHero(3);
        const carousel = new HeroCarousel(root);

        vi.advanceTimersByTime(6000);
        root.querySelector<HTMLButtonElement>('[data-hero-select="2"]')!.click();
        vi.advanceTimersByTime(320);
        expect(carousel.current).toBe(2);
        expect(root.querySelector('[data-hero-select="2"]')!.getAttribute('aria-current')).toBe('true');
        expect(root.querySelector('[data-hero-live]')!.getAttribute('aria-live')).toBe('polite');

        vi.advanceTimersByTime(6000);
        expect(carousel.current).toBe(2);
        vi.advanceTimersByTime(1000 + 320);
        expect(carousel.current).toBe(0);
    });

    it('pauses while hovered, focused, hidden or paused, and resumes with a full countdown', () => {
        const root = mountHero(2);
        const carousel = new HeroCarousel(root);

        root.dispatchEvent(new MouseEvent('mouseenter'));
        vi.advanceTimersByTime(20_000);
        expect(carousel.current).toBe(0);
        root.dispatchEvent(new MouseEvent('mouseleave'));
        expect(carousel.running).toBe(true);

        root.querySelector<HTMLButtonElement>('[data-hero-select="0"]')!.dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
        vi.advanceTimersByTime(20_000);
        expect(carousel.current).toBe(0);
        root.dispatchEvent(new FocusEvent('focusout', { relatedTarget: null }));

        const toggle = root.querySelector<HTMLButtonElement>('[data-hero-toggle]')!;
        toggle.click();
        expect(toggle.getAttribute('aria-label')).toBe('Play');
        vi.advanceTimersByTime(20_000);
        expect(carousel.current).toBe(0);
        toggle.click();
        expect(toggle.getAttribute('aria-label')).toBe('Pause');

        // Resuming never skips through the scenes missed while paused.
        vi.advanceTimersByTime(6999);
        expect(carousel.current).toBe(0);
        vi.advanceTimersByTime(1 + 320);
        expect(carousel.current).toBe(1);
    });

    it('never rotates for reduced motion, but scene buttons still work at once', () => {
        mockMotion(true);
        const root = mountHero(2);
        const carousel = new HeroCarousel(root);

        expect(carousel.running).toBe(false);
        expect(root.querySelector('[data-hero-toggle]')!.hasAttribute('hidden')).toBe(true);
        vi.advanceTimersByTime(30_000);
        expect(carousel.current).toBe(0);

        root.querySelector<HTMLButtonElement>('[data-hero-select="1"]')!.click();
        expect(active(root)).toBe(1);
    });
});

describe('Homepage hero character descent', () => {
    /** Two scenes; scene 2 has a figure standing on the lower edge that sinks as the page scrolls. */
    function mountDescent({ mobile = '1', blur = '6' } = {}): HTMLElement {
        document.body.innerHTML = `<section class="hero hero--animated" data-hero data-autoplay="1" data-duration="7000">
            <div class="hero-copies" data-hero-live><div class="hero-copy is-active" data-hero-scene="0"></div><div class="hero-copy" data-hero-scene="1" aria-hidden="true"></div></div>
            <button data-hero-select="0"></button><button data-hero-select="1"></button>
            <div class="hero-stage"><div class="hero-art is-active" data-hero-scene="0"></div>
            <div class="hero-art hero-art--floor" data-hero-scene="1" data-descent-range="75" data-descent-travel="100" data-descent-mobile="${mobile}" data-descent-blur="${blur}">
                <div class="hero-element"><div class="hero-element-scroll" data-descend><img data-src="/figure.webp" alt=""></div></div>
                <div class="hero-element"><div class="hero-element-scroll" data-drift="-100" id="drifter"><img data-src="/object.webp" alt=""></div></div></div></div>
        </section><section class="next"></section>`;
        const root = document.querySelector<HTMLElement>('[data-hero]')!;
        // The hero starts 100px down the page and is 600px tall; the figure is 480px tall.
        root.getBoundingClientRect = () => ({ top: 100 - window.scrollY, bottom: 700 - window.scrollY } as DOMRect);
        // The next section is 130px tall and starts right under the hero.
        (root.nextElementSibling as HTMLElement).getBoundingClientRect = () => ({ top: 700 - window.scrollY, bottom: 830 - window.scrollY } as DOMRect);
        Object.defineProperty(root, 'offsetHeight', { value: 600 });
        Object.defineProperty(root.querySelector('[data-descend]')!, 'offsetHeight', { value: 480 });

        return root;
    }
    const scrollTo = (y: number): void => { Object.defineProperty(window, 'scrollY', { value: y, configurable: true }); };
    const figure = (root: HTMLElement): HTMLElement => root.querySelector<HTMLElement>('[data-descend]')!;

    beforeEach(() => {
        vi.useFakeTimers();
        mockMotion(false);
        scrollTo(0);
    });
    afterEach(() => vi.useRealTimers());

    it('moves the figure in step with the scroll position, blurring it, and reverses on the way up', () => {
        const root = mountDescent();
        const { scroll } = new HeroCarousel(root);

        expect(figure(root).style.transform).toBe('');
        expect(root.style.getPropertyValue('--hero-next-height')).toBe('130px');

        // Full descent over 75% of 600px = 450px of scroll, sinking max(480, 450 × 1.2) = 540px.
        scrollTo(100 + 225);
        scroll.update();
        expect(figure(root).style.transform).toBe('translate3d(0, 270.0px, 0)');
        expect(figure(root).style.filter).toBe('blur(3.0px)');

        scrollTo(100 + 45);
        scroll.update();
        expect(figure(root).style.transform).toBe('translate3d(0, 54.0px, 0)');

        scrollTo(2000);
        scroll.update();
        expect(figure(root).style.transform).toBe('translate3d(0, 540.0px, 0)');

        scrollTo(0);
        scroll.update();
        expect(figure(root).style.transform).toBe('');
        expect(figure(root).style.filter).toBe('');
    });

    it('lets the other pictures drift up, fade and blur with the scroll, and come back', () => {
        const root = mountDescent();
        const { scroll } = new HeroCarousel(root);
        const drifter = root.querySelector<HTMLElement>('#drifter')!;

        scrollTo(100 + 225);
        scroll.update();
        expect(drifter.style.transform).toBe('translate3d(0, -50.0px, 0)');
        expect(drifter.style.opacity).toBe('0.55');
        expect(drifter.style.filter).toBe('blur(3.0px)');

        scrollTo(0);
        scroll.update();
        expect(drifter.style.transform).toBe('');
        expect(drifter.style.opacity).toBe('');
    });

    it('holds automatic rotation while the hero is scrolled and resumes at the top', () => {
        const root = mountDescent();
        const carousel = new HeroCarousel(root);

        scrollTo(300);
        carousel.scroll.update();
        expect(carousel.running).toBe(false);
        vi.advanceTimersByTime(20_000);
        expect(carousel.current).toBe(0);

        scrollTo(0);
        carousel.scroll.update();
        expect(carousel.running).toBe(true);
    });

    it('keeps the figure still on phones when its scene turns the phone descent off', () => {
        window.matchMedia = vi.fn().mockImplementation((query: string) => ({ matches: query.includes('max-width'), addEventListener: vi.fn(), removeEventListener: vi.fn() }));
        const root = mountDescent({ mobile: '0' });
        const { scroll } = new HeroCarousel(root);

        scrollTo(400);
        scroll.update();
        expect(figure(root).style.transform).toBe('');
    });

    it('never moves the figure for reduced motion', () => {
        mockMotion(true);
        const root = mountDescent();
        const { scroll } = new HeroCarousel(root);

        scrollTo(400);
        scroll.update();
        expect(figure(root).style.transform).toBe('');
        expect(figure(root).style.filter).toBe('');
    });
});
