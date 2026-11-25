import { afterEach, describe, expect, it, vi } from 'vitest';
import { startSectionMotion } from '../../js/section-motion';

let stop: (() => void) | undefined;
const originalAnimate = Object.getOwnPropertyDescriptor(HTMLElement.prototype, 'animate');

afterEach(() => {
    stop?.();
    stop = undefined;
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
    document.documentElement.classList.remove('js-motion');
    document.body.innerHTML = '';
    if (originalAnimate) Object.defineProperty(HTMLElement.prototype, 'animate', originalAnimate);
    else Reflect.deleteProperty(HTMLElement.prototype, 'animate');
});

function environment() {
    let callback: IntersectionObserverCallback;
    let preferenceChanged: (() => void) | undefined;
    const media = { matches: false, addEventListener: vi.fn((_name, listener) => { preferenceChanged = listener; }), removeEventListener: vi.fn() };
    const observe = vi.fn();
    const unobserve = vi.fn();
    const disconnect = vi.fn();
    const cancel = vi.fn();
    const animate = vi.fn((_frames: Keyframe[], _options: KeyframeAnimationOptions) => ({ cancel, onfinish: null } as unknown as Animation));
    vi.stubGlobal('matchMedia', () => media);
    vi.stubGlobal('IntersectionObserver', class {
        constructor(listener: IntersectionObserverCallback) { callback = listener; }
        observe = observe;
        unobserve = unobserve;
        disconnect = disconnect;
    });
    vi.stubGlobal('Animation', class {});
    Object.defineProperty(HTMLElement.prototype, 'animate', { configurable: true, writable: true, value: animate });
    return {
        observe, unobserve, disconnect, animate, cancel,
        intersect: (...targets: Element[]) => callback(targets.map(target => ({ target, isIntersecting: true }) as IntersectionObserverEntry), {} as IntersectionObserver),
        reduce: () => { media.matches = true; preferenceChanged?.(); },
    };
}

describe('Shared public and app scroll motion', () => {
    it('leaves public and app content readable without IntersectionObserver', () => {
        document.body.innerHTML = '<main data-scroll-page><section>Readable content</section></main>';
        vi.stubGlobal('IntersectionObserver', undefined);
        Reflect.deleteProperty(window, 'IntersectionObserver');
        stop = startSectionMotion();
        expect(document.querySelector('section')!.getAttribute('style')).toBeNull();
        expect(document.body.textContent).toBe('Readable content');
    });

    it('does not initialize scroll effects when reduced motion is requested', () => {
        document.body.innerHTML = '<main data-scroll-page><section>Readable content</section></main>';
        vi.stubGlobal('matchMedia', () => ({ matches: true }));
        const observer = vi.fn();
        vi.stubGlobal('IntersectionObserver', observer);
        stop = startSectionMotion();
        expect(observer).not.toHaveBeenCalled();
        expect(document.body.textContent).toBe('Readable content');
    });

    it('reveals panels once in reading order without animating their wrapper, controls or dialogs', () => {
        document.body.innerHTML = '<main data-scroll-page><section id="page"><header class="public-page-heading">Heading</header><section id="one">First</section><section id="two">Second</section><button class="rounded-2xl">Save</button><div role="dialog"><section>Modal</section></div></section></main>';
        const motion = environment();
        stop = startSectionMotion();
        const heading = document.querySelector('header')!;
        const first = document.querySelector('#one')!;
        const second = document.querySelector('#two')!;
        expect(motion.observe.mock.calls.map(([target]) => target)).toEqual([heading, first, second]);
        expect(motion.animate).not.toHaveBeenCalled();
        expect(first.classList.contains('scroll-reveal-pending')).toBe(true);
        motion.intersect(first, second);
        expect(motion.animate).toHaveBeenCalledTimes(2);
        expect(first.classList.contains('scroll-reveal-pending')).toBe(false);
        expect(motion.animate.mock.calls[0]?.[1]).toMatchObject({ duration: 950, delay: 0 });
        expect(motion.animate.mock.calls[1]?.[1]).toMatchObject({ delay: 120 });
        motion.intersect(first);
        expect(motion.animate).toHaveBeenCalledTimes(2);
    });

    it('discovers asynchronously loaded panels and route replacements, and stops watching removed content', async () => {
        document.body.innerHTML = '<main data-scroll-page><section id="old">Old page</section></main>';
        const motion = environment();
        stop = startSectionMotion();
        const old = document.querySelector('#old')!;
        document.querySelector('main')!.innerHTML = '<section><header class="public-page-heading">Next page</header><article>Loaded content</article></section>';
        await new Promise(resolve => setTimeout(resolve, 0));
        expect(motion.unobserve).toHaveBeenCalledWith(old);
        expect(motion.observe).toHaveBeenCalledWith(document.querySelector('header'));
        expect(motion.observe).toHaveBeenCalledWith(document.querySelector('article'));
    });

    it('preserves existing homepage reveals and leaves hero animation and live status messages alone', () => {
        document.body.innerHTML = '<main data-scroll-page><section data-reveal><article>Existing card</article></section><section data-logo-hero><article>Hero</article></section><div role="status"><section>Loading</section></div></main>';
        const motion = environment();
        stop = startSectionMotion();
        const target = document.querySelector('[data-reveal]')!;
        expect(motion.observe).toHaveBeenCalledTimes(1);
        motion.intersect(target);
        expect(target.classList.contains('is-revealed')).toBe(true);
        expect(motion.animate).not.toHaveBeenCalled();
    });

    it('cancels motion when reduced motion is enabled and reveals pending content', () => {
        document.body.innerHTML = '<main data-scroll-page><article>Card</article><section data-reveal>Pending</section></main>';
        const motion = environment();
        stop = startSectionMotion();
        motion.intersect(document.querySelector('article')!);
        motion.reduce();
        expect(motion.cancel).toHaveBeenCalled();
        expect(motion.disconnect).toHaveBeenCalled();
        expect(document.querySelector('[data-reveal]')!.classList.contains('is-revealed')).toBe(true);
        expect(document.querySelector('.scroll-reveal-pending')).toBeNull();
    });

    it('leaves content already on screen as it is and animates only what is below the fold', () => {
        document.body.innerHTML = '<main data-scroll-page><section id="top">Thread</section><section id="below">Replies further down</section><section id="card" data-reveal>Card</section></main>';
        const motion = environment();
        const place = (selector: string, top: number) => vi.spyOn(document.querySelector<HTMLElement>(selector)!, 'getBoundingClientRect')
            .mockReturnValue({ top, bottom: top + 200, width: 600, height: 200 } as DOMRect);
        place('#top', 100);
        place('#card', 300);
        place('#below', window.innerHeight + 400);
        stop = startSectionMotion();
        expect(document.querySelector('#top')!.classList.contains('scroll-reveal-pending')).toBe(false);
        expect(document.querySelector('#card')!.classList.contains('is-revealed')).toBe(true);
        expect(motion.observe.mock.calls.map(([target]) => target)).toEqual([document.querySelector('#below')]);
        expect(document.querySelector('#below')!.classList.contains('scroll-reveal-pending')).toBe(true);
    });

    it('shows keyboard-focused content immediately and disconnects on unmount', () => {
        document.body.innerHTML = '<main data-scroll-page><section data-reveal><button>Continue</button></section></main>';
        const motion = environment();
        stop = startSectionMotion();
        document.querySelector('button')!.focus();
        expect(document.querySelector('section')!.classList.contains('is-revealed')).toBe(true);
        stop();
        expect(motion.disconnect).toHaveBeenCalled();
    });
});
