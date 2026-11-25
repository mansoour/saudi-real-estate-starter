import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { startFloatingActions } from '../../js/floating-actions';

let stop: (() => void) | undefined;
let phone = true;

function scrollTo(y: number): void {
    Object.defineProperty(window, 'scrollY', { configurable: true, value: y });
    window.dispatchEvent(new Event('scroll'));
}

beforeEach(() => {
    phone = true;
    vi.stubGlobal('matchMedia', (query: string) => ({ matches: query.includes('max-width') && phone }));
    // At once, and handing back no frame to wait for.
    vi.stubGlobal('requestAnimationFrame', (callback: FrameRequestCallback) => {
        callback(0);
        return 0;
    });
    Object.defineProperty(document.documentElement, 'scrollHeight', { configurable: true, value: 5000 });
    scrollTo(0);
});

afterEach(() => {
    stop?.();
    stop = undefined;
    vi.unstubAllGlobals();
    document.body.innerHTML = '';
});

describe('Floating WhatsApp button and badge', () => {
    it('wait until the homepage hero is scrolled past', () => {
        document.body.innerHTML = '<section data-floating-after></section>';
        const hero = document.querySelector('section')!;
        hero.getBoundingClientRect = () => ({ bottom: 700 }) as DOMRect;
        stop = startFloatingActions();
        expect(document.body.hasAttribute('data-floating-past')).toBe(false);

        hero.getBoundingClientRect = () => ({ bottom: 40 }) as DOMRect;
        scrollTo(700);
        expect(document.body.hasAttribute('data-floating-past')).toBe(true);
    });

    it('step aside on phones while the page scrolls down, and come back on the way up and at the end', () => {
        stop = startFloatingActions();
        scrollTo(600);
        expect(document.body.hasAttribute('data-floating-hidden')).toBe(true);

        scrollTo(450);
        expect(document.body.hasAttribute('data-floating-hidden')).toBe(false);

        scrollTo(4300);
        expect(document.body.hasAttribute('data-floating-hidden')).toBe(false);
    });

    it('step aside on phones while a field is typed in, but not for a checkbox', () => {
        document.body.innerHTML = '<input type="search"><input type="checkbox">';
        stop = startFloatingActions();
        document.querySelector<HTMLInputElement>('[type="search"]')!.focus();
        expect(document.body.hasAttribute('data-floating-hidden')).toBe(true);
        document.querySelector<HTMLInputElement>('[type="checkbox"]')!.focus();
        expect(document.body.hasAttribute('data-floating-hidden')).toBe(false);
    });

    it('stay put on computers while the page scrolls down', () => {
        phone = false;
        stop = startFloatingActions();
        scrollTo(600);
        expect(document.body.hasAttribute('data-floating-hidden')).toBe(false);
    });

    it('play the heartbeat only the first time', () => {
        stop = startFloatingActions();
        document.dispatchEvent(Object.assign(new Event('animationend'), { animationName: 'whatsapp-beat' }));
        expect(document.body.hasAttribute('data-floating-seen')).toBe(true);
    });
});
