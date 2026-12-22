import { afterEach, describe, expect, it, vi } from 'vitest';
import { startMotion } from '../../js/motion';

afterEach(() => {
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
    document.documentElement.classList.remove('js-motion');
    document.body.innerHTML = '';
});

describe('Public section reveals', () => {
    it('closes another FAQ with animation and keeps unrelated disclosures open', () => {
        document.body.innerHTML = '<div data-accordion><details data-animate><summary>One</summary><div>Answer one</div></details><details data-animate><summary>Two</summary><div>Answer two</div></details></div><details data-animate><summary>Other</summary><div>Other answer</div></details>';
        vi.stubGlobal('matchMedia', () => ({ matches: false }));
        const details = Array.from(document.querySelectorAll('details'));
        const closures: Array<() => void> = [];
        details.forEach(row => {
            Object.defineProperty(row.querySelector('div'), 'animate', { value: (_frames: unknown, options: { duration: number }) => {
                const animation = { cancel: vi.fn(), onfinish: null as (() => void) | null };
                if (options.duration === 280) closures.push(() => animation.onfinish?.());
                return animation;
            } });
        });
        startMotion();
        details[0]!.querySelector('summary')!.click();
        details[2]!.querySelector('summary')!.click();
        details[1]!.querySelector('summary')!.click();
        closures.forEach(finish => finish());
        expect(details[0]!.open).toBe(false);
        expect(details[1]!.open).toBe(true);
        expect(details[2]!.open).toBe(true);
    });

    it('opens only one FAQ immediately with reduced motion or unavailable animation', () => {
        document.body.innerHTML = '<div data-accordion><details name="faq" data-animate><summary>One</summary><div>Answer</div></details><details name="faq" data-animate><summary>Two</summary><div>Answer</div></details></div>';
        vi.stubGlobal('matchMedia', () => ({ matches: true }));
        startMotion();
        const details = Array.from(document.querySelectorAll('details'));
        details[0]!.querySelector('summary')!.click();
        details[1]!.querySelector('summary')!.click();
        expect(details[0]!.open).toBe(false);
        expect(details[1]!.open).toBe(true);
    });

    it('preserves animated opening and closing with the FAQ summary icon markup', () => {
        document.body.innerHTML = '<details data-animate><summary><span>Question</span><span aria-hidden="true">+</span></summary><div><p>Answer</p></div></details>';
        vi.stubGlobal('matchMedia', () => ({ matches: false }));
        const details = document.querySelector('details')!;
        const content = details.querySelector('div')!;
        Object.defineProperty(content, 'offsetHeight', { value: 96 });
        Object.defineProperty(content, 'scrollHeight', { value: 96 });
        const animations: Array<{ onfinish: (() => void) | null; cancel: () => void }> = [];
        const animate = vi.fn(() => {
            const animation = { onfinish: null as (() => void) | null, cancel: vi.fn() };
            animations.push(animation);
            return animation as unknown as Animation;
        });
        Object.defineProperty(content, 'animate', { value: animate });
        startMotion();

        details.querySelector('summary')!.click();
        expect(details.open).toBe(true);
        expect(animate).toHaveBeenNthCalledWith(1, [{ height: '0px', opacity: 0 }, { height: '96px', opacity: 1 }], { duration: 320, easing: 'cubic-bezier(.4, 0, .2, 1)' });
        details.querySelector('summary')!.click();
        expect(details.open).toBe(true);
        expect(animate).toHaveBeenNthCalledWith(2, [{ height: '96px', opacity: 1 }, { height: '0px', opacity: 0 }], { duration: 280, easing: 'cubic-bezier(.4, 0, .2, 1)' });
        animations[1]!.onfinish!();
        expect(details.open).toBe(false);
    });

    it('keeps content visible when the observer cannot initialize', () => {
        document.body.innerHTML = '<article data-reveal>Readable content</article>';
        vi.stubGlobal('matchMedia', () => ({ matches: false }));
        vi.stubGlobal('IntersectionObserver', class {
            constructor() { throw new Error('Observer unavailable'); }
        });

        expect(() => startMotion()).not.toThrow();
        expect(document.documentElement.classList.contains('js-motion')).toBe(false);
        expect(document.body.textContent).toBe('Readable content');
    });

    it('keeps content visible without scroll animation when reduced motion is requested', () => {
        document.body.innerHTML = '<article data-reveal>Readable content</article>';
        vi.stubGlobal('matchMedia', () => ({ matches: true }));
        const observer = vi.fn();
        vi.stubGlobal('IntersectionObserver', observer);

        startMotion();

        expect(observer).not.toHaveBeenCalled();
        expect(document.documentElement.classList.contains('js-motion')).toBe(false);
    });
});
