import { afterEach, describe, expect, it, vi } from 'vitest';
import { startHomepage, startLogoRows } from '../../js/homepage';

afterEach(() => { vi.useRealTimers(); vi.restoreAllMocks(); vi.unstubAllGlobals(); document.body.innerHTML = ''; document.documentElement.dir = 'ltr'; });

describe('Homepage motion', () => {
    it('preserves the final server count when reduced motion is requested', () => {
        document.body.innerHTML = '<span data-count="125">125</span>';
        vi.stubGlobal('matchMedia', () => ({ matches: true }));
        const observe = vi.fn();
        vi.stubGlobal('IntersectionObserver', observe);
        startHomepage();
        expect(observe).not.toHaveBeenCalled();
        expect(document.body.textContent).toBe('125');
    });

    it('counts only after intersection and reaches the exact final value', () => {
        document.documentElement.lang = 'en';
        document.body.innerHTML = '<span data-count="125">125</span>';
        vi.stubGlobal('matchMedia', () => ({ matches: false }));
        let intersect: IntersectionObserverCallback;
        const unobserve = vi.fn();
        vi.stubGlobal('IntersectionObserver', class {
            constructor(callback: IntersectionObserverCallback) { intersect = callback; }
            observe() {}
            unobserve = unobserve;
        });
        const frames: FrameRequestCallback[] = [];
        vi.stubGlobal('requestAnimationFrame', (callback: FrameRequestCallback) => { frames.push(callback); return frames.length; });
        startHomepage();
        const target = document.querySelector('span')!;
        const bounds = target.getBoundingClientRect();
        const entry = { target, time: 0, boundingClientRect: bounds, intersectionRect: bounds, rootBounds: bounds, intersectionRatio: 0, isIntersecting: false };
        intersect!([entry], {} as IntersectionObserver);
        expect(frames).toHaveLength(0);
        intersect!([{ ...entry, isIntersecting: true, intersectionRatio: 1 }], {} as IntersectionObserver);
        frames.shift()!(0);
        expect(target.textContent).toBe('0');
        frames.shift()!(1200);
        expect(target.textContent).toBe('125');
        expect(frames).toHaveLength(0);
        expect(unobserve).toHaveBeenCalledWith(target);
    });

    const markup = (rows = 1) => '<section class="logo-marquee" style="--logo-duration:45s">' + Array.from({ length: rows }, (_, row) => `<div data-logo-row><div class="logo-marquee-track" style="column-gap:32px">${['A', 'B', 'C'].map(name => `<div class="logo-marquee-item"><a class="logo-marquee-link" href="/app/universities/${row}${name}"><img src="/${name}.png" alt="${name}"></a></div>`).join('')}</div></div>`).join('') + '</section>';
    function motionEnvironment(loaded = true) {
        vi.useFakeTimers();
        vi.stubGlobal('matchMedia', () => ({ matches: false }));
        vi.spyOn(HTMLImageElement.prototype, 'complete', 'get').mockImplementation(function (this: HTMLImageElement) { return loaded || !this.isConnected; });
        vi.spyOn(HTMLImageElement.prototype, 'naturalWidth', 'get').mockReturnValue(104);
        vi.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockImplementation(function (this: HTMLElement) {
            return { width: this.hasAttribute('data-logo-row') ? 640 : 120 } as DOMRect;
        });
        const frames: FrameRequestCallback[] = [];
        vi.stubGlobal('requestAnimationFrame', (callback: FrameRequestCallback) => { frames.push(callback); return frames.length; });
        return frames;
    }

    it('leaves the logos to load lazily until the strip comes near the screen', () => {
        document.body.innerHTML = markup(1).replaceAll('<img ', '<img loading="lazy" ');
        motionEnvironment(false);
        let near: IntersectionObserverCallback;
        let margin: string | undefined;
        vi.stubGlobal('IntersectionObserver', class {
            constructor(callback: IntersectionObserverCallback, options?: IntersectionObserverInit) { near = callback; margin = options?.rootMargin; }
            observe() {}
            unobserve() {}
        });
        startHomepage();
        const images = [...document.querySelectorAll('img')];
        expect(images.some(image => image.loading === 'eager')).toBe(false);
        expect(margin).toBe('600px 0px');

        const section = document.querySelector('.logo-marquee')!;
        near!([{ target: section, isIntersecting: true } as unknown as IntersectionObserverEntry], {} as IntersectionObserver);
        expect(images.every(image => image.loading === 'eager')).toBe(true);
    });

    it('loads every image, shows the rows together, then starts movement', async () => {
        document.body.innerHTML = markup(2);
        const frames = motionEnvironment(false);
        const preparation = startLogoRows();
        const images = [...document.querySelectorAll('img')];
        images.slice(0, -1).forEach(image => image.dispatchEvent(new Event('load')));
        await Promise.resolve();
        expect(document.querySelector('.logo-marquee')!.classList.contains('is-loaded')).toBe(false);
        expect(frames).toHaveLength(0);
        images.at(-1)!.dispatchEvent(new Event('load'));
        await preparation;
        expect(document.querySelector('.logo-marquee')!.classList.contains('is-loaded')).toBe(true);
        expect(images.every(image => image.loading === 'eager')).toBe(true);
        // Movement starts as soon as every row is ready (no fade to wait for).
        expect(frames).toHaveLength(2);
    });

    it.each(['ltr', 'rtl'])('recycles individual logos indefinitely in %s without a full-list reset', async direction => {
        document.documentElement.dir = direction;
        document.body.innerHTML = markup();
        const frames = motionEnvironment();
        const originalImages = [...document.querySelectorAll('img')];
        await startLogoRows();
        expect(originalImages.every(image => image.isConnected)).toBe(true);
        vi.advanceTimersByTime(450);
        const track = document.querySelector<HTMLElement>('.logo-marquee-track')!;
        const originalCount = track.children.length;
        expect(originalCount).toBe(9); // Whole ABC sequences cover the viewport plus both edge buffers.
        const initialFirst = track.firstElementChild;
        const initialLast = track.lastElementChild;
        for (let index = 0; index <= 255; index++) { frames.shift()!(index * 50); }
        if (direction === 'rtl') { expect(track.lastElementChild).toBe(initialFirst); }
        else { expect(track.firstElementChild).toBe(initialLast); }
        expect(track.children.length).toBe(originalCount);
        for (let index = 256; index < 5000; index++) { frames.shift()!(index * 50); }
        expect(track.children.length).toBe(originalCount);
        const offset = Number(track.style.transform.match(/translate3d\(([-.\d]+)px/)![1]);
        // One logo always waits past the edge it enters from: the left in ltr, the right in rtl.
        if (direction === 'rtl') {
            expect(offset).toBeGreaterThan(0);
            expect(offset).toBeLessThanOrEqual(152);
        } else {
            expect(offset).toBeGreaterThanOrEqual(-152);
            expect(offset).toBeLessThan(0);
        }
        expect(track.querySelectorAll('a')).toHaveLength(originalCount);
        expect(frames).toHaveLength(1);
    });

    it('waits for every copied image to decode and preserves loaded nodes during resizing', async () => {
        document.body.innerHTML = markup();
        const frames = motionEnvironment();
        let resize: ResizeObserverCallback;
        vi.stubGlobal('ResizeObserver', class {
            constructor(callback: ResizeObserverCallback) { resize = callback; }
            observe() {}
        });
        const originals = [...document.querySelectorAll('img')];
        const row = document.querySelector<HTMLElement>('[data-logo-row]')!;
        let width = 640;
        Object.defineProperty(row, 'getBoundingClientRect', { configurable: true, value: () => ({ width }) as DOMRect });
        const pending: Array<() => void> = [];
        const decode = vi.fn(function (this: HTMLImageElement) {
            return this.isConnected ? Promise.resolve() : new Promise<void>(resolve => pending.push(resolve));
        });
        Object.defineProperty(HTMLImageElement.prototype, 'decode', { configurable: true, value: decode });
        try {
            const preparation = startLogoRows();
            await vi.waitFor(() => expect(pending).toHaveLength(6));
            expect(document.querySelector('.logo-marquee')!.classList.contains('is-loaded')).toBe(false);
            expect(originals.every(image => image.isConnected)).toBe(true);
            pending.splice(0).forEach(resolve => resolve());
            await preparation;
            expect(decode).toHaveBeenCalledTimes(9);
            expect(document.querySelector('.logo-marquee')!.classList.contains('is-loaded')).toBe(true);
            vi.advanceTimersByTime(450);
            frames.shift()!(0);
            frames.shift()!(50);
            for (let index = 2; index <= 255; index++) { frames.shift()!(index * 50); }
            const track = row.querySelector<HTMLElement>('.logo-marquee-track')!;
            const currentImages = [...track.querySelectorAll('img')];
            const transform = track.style.transform;
            width = 1280;
            resize!([], {} as ResizeObserver);
            await vi.waitFor(() => expect(pending).toHaveLength(3));
            expect(currentImages.every(image => image.isConnected)).toBe(true);
            expect(track.querySelectorAll('img')).toHaveLength(9);
            pending.splice(0).forEach(resolve => resolve());
            await vi.waitFor(() => expect(track.querySelectorAll('img')).toHaveLength(12));
            expect(currentImages.every(image => image.isConnected)).toBe(true);
            expect(track.style.transform).toBe(transform);
            expect([...track.querySelectorAll('img')].slice(-3).map(image => image.alt)).toEqual(['C', 'A', 'B']);
        } finally {
            delete (HTMLImageElement.prototype as { decode?: unknown }).decode;
        }
    });

    it('pauses only the hovered row and resumes without a jump', async () => {
        document.body.innerHTML = markup(2);
        const frames = motionEnvironment();
        await startLogoRows();
        vi.advanceTimersByTime(450);
        const rows = document.querySelectorAll<HTMLElement>('[data-logo-row]');
        const tracks = document.querySelectorAll<HTMLElement>('.logo-marquee-track');
        frames.shift()!(0); frames.shift()!(0);
        rows[0]!.querySelector('img')!.dispatchEvent(new MouseEvent('pointerover', { bubbles: true }));
        const stopped = tracks[0]!.style.transform;
        frames.shift()!(50); frames.shift()!(50);
        expect(tracks[0]!.style.transform).toBe(stopped);
        expect(tracks[1]!.style.transform).not.toBe(stopped);
        rows[0]!.dispatchEvent(new MouseEvent('pointerleave'));
        frames.shift()!(100); frames.shift()!(100);
        expect(tracks[0]!.style.transform).not.toBe(stopped);
    });

    it('omits failed images instead of leaving empty logo frames', async () => {
        document.body.innerHTML = markup();
        motionEnvironment(false);
        const preparation = startLogoRows();
        const images = document.querySelectorAll('img');
        images[0]!.dispatchEvent(new Event('error'));
        images[1]!.dispatchEvent(new Event('load'));
        images[2]!.dispatchEvent(new Event('load'));
        await preparation;
        vi.advanceTimersByTime(450);
        expect(document.querySelector('img[alt="A"]')).toBeNull();
        expect(document.querySelector('[data-logo-row]')!.classList.contains('is-ready')).toBe(true);
    });
});
