import { afterEach, describe, expect, it, vi } from 'vitest';
import { startHeroLogo } from '../../js/hero-logo';

afterEach(() => {
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
    document.body.innerHTML = '';
});

function setup(reduced = false): { source: HTMLElement; target: HTMLElement; scroll: (position: number) => void } {
    document.body.innerHTML = '<section data-logo-hero><div data-logo-source data-scroll="1" data-trigger="80" data-blur="6">the site</div></section><div><div data-logo-target>the site</div></div>';
    const source = document.querySelector<HTMLElement>('[data-logo-source]')!;
    const target = document.querySelector<HTMLElement>('[data-logo-target]')!;
    let scrollY = 0;
    let pending: FrameRequestCallback | undefined;
    const scrollListeners: EventListener[] = [];
    vi.spyOn(window, 'addEventListener').mockImplementation((event, listener) => {
        if (event === 'scroll' && typeof listener === 'function') scrollListeners.push(listener);
    });
    vi.spyOn(window, 'scrollY', 'get').mockImplementation(() => scrollY);
    vi.spyOn(window, 'innerHeight', 'get').mockReturnValue(800);
    vi.stubGlobal('matchMedia', () => ({ matches: reduced, addEventListener: vi.fn() }));
    vi.stubGlobal('requestAnimationFrame', (callback: FrameRequestCallback) => { pending = callback; return 1; });
    vi.stubGlobal('ResizeObserver', undefined);
    const box = (left: number, top: number, width: number, height: number) => ({ left, top: top - scrollY, width, height, bottom: top + height - scrollY }) as DOMRect;
    vi.spyOn(source, 'getBoundingClientRect').mockImplementation(() => box(800, 200, 180, 72));
    vi.spyOn(target, 'getBoundingClientRect').mockImplementation(() => box(940, 1100, 64, 25.6));
    vi.spyOn(source.parentElement!, 'getBoundingClientRect').mockImplementation(() => box(0, 0, 1200, 720));
    return {
        source, target,
        scroll: position => {
            scrollY = position;
            scrollListeners.forEach(listener => listener(new Event('scroll')));
            const callback = pending;
            pending = undefined;
            callback?.(0);
        },
    };
}

describe('Hero logo transfer', () => {
    it('shrinks and blurs with scroll, settles sharp, and reverses without replacing the image', async () => {
        const { source, target, scroll } = setup();
        await startHeroLogo();
        scroll(0);
        const floating = document.querySelector<HTMLElement>('.brand-transfer-floating')!;
        expect(source.style.visibility).toBe('');
        expect(target.style.visibility).toBe('hidden');

        scroll(456.4);
        expect(floating.style.visibility).toBe('visible');
        expect(floating.style.transform).toContain('scale(0.677');
        expect(floating.style.filter).toBe('blur(6px)');
        expect(source.style.visibility).toBe('hidden');

        scroll(1000);
        expect(target.style.visibility).toBe('');
        expect(floating.style.visibility).toBe('hidden');
        expect(parseFloat(floating.style.filter.slice(5))).toBeLessThan(0.01);

        scroll(0);
        expect(source.style.visibility).toBe('');
        expect(document.querySelector('.brand-transfer-floating')).toBe(floating);
    });

    it('keeps static logos when reduced motion is requested', async () => {
        const { source, target } = setup(true);
        await startHeroLogo();
        expect(document.querySelector('.brand-transfer-floating')).toBeNull();
        expect(source.style.visibility).toBe('');
        expect(target.style.visibility).toBe('');
    });

    it('keeps the hero logo when the destination section is disabled', async () => {
        const { source, target } = setup();
        target.remove();
        await startHeroLogo();
        expect(document.querySelector('.brand-transfer-floating')).toBeNull();
        expect(source.style.visibility).toBe('');
    });

    it('leaves both originals visible when image decoding is unavailable', async () => {
        const { source, target } = setup();
        source.innerHTML = '<img src="/logo.webp" alt="the site">';
        await startHeroLogo();
        expect(document.querySelector('.brand-transfer-floating')).toBeNull();
        expect(source.style.visibility).toBe('');
        expect(target.style.visibility).toBe('');
    });

    it('waits for decoding before hiding originals and reuses the decoded copy', async () => {
        const { source, target, scroll } = setup();
        source.innerHTML = '<img src="/logo.webp" alt="the site">';
        const copy = source.cloneNode(true) as HTMLElement;
        const image = copy.querySelector('img')!;
        let finish!: () => void;
        const decoded = new Promise<void>(resolve => { finish = resolve; });
        Object.defineProperty(image, 'decode', { value: () => decoded });
        vi.spyOn(source, 'cloneNode').mockReturnValue(copy);

        const startup = startHeroLogo();
        expect(source.style.visibility).toBe('');
        expect(target.style.visibility).toBe('');
        finish();
        await startup;
        scroll(456.4);
        expect(copy.style.visibility).toBe('visible');
        scroll(1000);
        scroll(456.4);
        expect(copy.querySelector('img')).toBe(image);
    });
});
