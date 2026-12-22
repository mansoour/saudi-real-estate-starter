/** Homepage motion enhances server-rendered content; final counts work without JavaScript. */
export function startHomepage(): void {
    const reduced = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
    const targets = document.querySelectorAll<HTMLElement>('[data-count]');
    if (!reduced() && 'IntersectionObserver' in window && targets.length) {
        const formatter = new Intl.NumberFormat(document.documentElement.lang || 'en');
        const observer = new IntersectionObserver((entries) => {
            for (const entry of entries) {
                if (!entry.isIntersecting) { continue; }
                observer.unobserve(entry.target);
                const target = entry.target as HTMLElement;
                const total = Number(target.dataset.count);
                if (!Number.isFinite(total) || total < 0 || reduced()) { continue; }
                let started: number | null = null;
                const tick = (time: number) => {
                    started ??= time;
                    const progress = reduced() ? 1 : Math.min((time - started) / 1200, 1);
                    const eased = 1 - (1 - progress) ** 3;
                    target.textContent = formatter.format(Math.round(total * eased));
                    if (progress < 1) { requestAnimationFrame(tick); }
                };
                requestAnimationFrame(tick);
            }
        }, { threshold: 0.5 });
        targets.forEach(target => observer.observe(target));
    }
    startLogoRowsWhenNear();
    startHeroSlides(reduced);
}

/**
 * The opening's pictures take turns, fading into each other every few seconds; the dots pick
 * one. Paused while the tab is hidden; still for visitors who ask for less motion.
 */
function startHeroSlides(reduced: () => boolean): void {
    const slides = Array.from(document.querySelectorAll<HTMLElement>('[data-home-slide]'));
    const dots = Array.from(document.querySelectorAll<HTMLButtonElement>('[data-home-dot]'));
    if (slides.length < 2) { return; }
    let current = 0;
    let timer: number | undefined;
    const show = (index: number) => {
        current = (index + slides.length) % slides.length;
        slides.forEach((slide, i) => slide.classList.toggle('is-active', i === current));
        dots.forEach((dot, i) => { dot.classList.toggle('is-active', i === current); dot.setAttribute('aria-current', i === current ? 'true' : 'false'); });
    };
    const schedule = () => {
        window.clearInterval(timer);
        if (reduced()) { return; }
        timer = window.setInterval(() => { if (!document.hidden) { show(current + 1); } }, 6500);
    };
    dots.forEach((dot, i) => dot.addEventListener('click', () => { show(i); schedule(); }));
    schedule();
}

/**
 * The logo strips get ready (their pictures load) as they come near the screen, never during the
 * page's first load: they sit below the first screen.
 */
function startLogoRowsWhenNear(): void {
    const sections = Array.from(document.querySelectorAll<HTMLElement>('.logo-marquee'));
    if (!sections.length) { return; }
    if (!('IntersectionObserver' in window)) { void startLogoRows(sections); return; }
    const observer = new IntersectionObserver((entries) => {
        for (const entry of entries) {
            if (!entry.isIntersecting) { continue; }
            observer.unobserve(entry.target);
            void startLogoRows([entry.target as HTMLElement]);
        }
    }, { rootMargin: '600px 0px' });
    sections.forEach(section => observer.observe(section));
}

/** Each image element must finish loading and decoding, including copied frames. */
async function prepareLogoImage(image: HTMLImageElement): Promise<boolean> {
    image.loading = 'eager';
    const loaded = image.complete
        ? image.naturalWidth > 0
        : await new Promise<boolean>(resolve => {
            image.addEventListener('load', () => resolve(true), { once: true });
            image.addEventListener('error', () => resolve(false), { once: true });
        });
    if (loaded) {
        try { await image.decode?.(); } catch { /* Loaded images work when decoding is unsupported. */ }
    }
    return loaded;
}

/** Prepare the complete queue before revealing any row. */
export async function startLogoRows(sections: HTMLElement[] = Array.from(document.querySelectorAll<HTMLElement>('.logo-marquee'))): Promise<void> {
    await Promise.all(sections.map(async section => {
        section.classList.add('is-loading');
        const images = Array.from(section.querySelectorAll<HTMLImageElement>('.logo-marquee-track img'));
        await Promise.all(images.map(async image => {
            if (!await prepareLogoImage(image)) { image.closest('.logo-marquee-item')?.remove(); }
        }));
        const reduced = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
        const starts = await Promise.all(Array.from(section.querySelectorAll<HTMLElement>('[data-logo-row]')).map(row => recycleRow(row, reduced)));
        // Move the logos past the edge first, then show the row: nothing is ever seen in place.
        starts.forEach(start => start?.());
        section.classList.remove('is-loading');
        section.classList.add('is-loaded');
    }));
}

/** Keep decoded elements alive throughout every wrap and resize. */
async function recycleRow(row: HTMLElement, reduced: () => boolean): Promise<(() => void) | undefined> {
    const track = row.querySelector<HTMLElement>('.logo-marquee-track');
    if (!track || !track.children.length) { return; }
    const originals = Array.from(track.children) as HTMLElement[];
    originals.forEach((item, index) => { item.dataset.logoIndex = String(index); });
    const rtl = document.documentElement.dir === 'rtl';
    const seconds = parseFloat(getComputedStyle(row).getPropertyValue('--logo-duration')) || 45;
    const speed = Math.min(18, 540 / seconds);
    let step = 0;
    let offset = 0;
    let width = -1;
    let previous: number | null = null;
    let preparing = false;
    const fill = async () => {
        const currentWidth = row.getBoundingClientRect().width;
        if (currentWidth <= 0 || currentWidth === width) { return; }
        const first = track.firstElementChild as HTMLElement;
        const nextStep = first.getBoundingClientRect().width + (parseFloat(getComputedStyle(track).columnGap) || 0);
        if (nextStep <= 0) { return; }
        preparing = true;
        const needed = Math.max(originals.length, Math.ceil((Math.ceil(currentWidth / nextStep) + 3) / originals.length) * originals.length);
        const additions: HTMLElement[] = [];
        const tailIndex = Number((track.lastElementChild as HTMLElement).dataset.logoIndex);
        for (let index = 0; index < needed - track.children.length; index++) {
            const item = originals[(tailIndex + index + 1) % originals.length]!.cloneNode(true) as HTMLElement;
            item.setAttribute('aria-hidden', 'true');
            item.querySelectorAll<HTMLAnchorElement>('a').forEach(link => { link.tabIndex = -1; });
            additions.push(item);
        }
        const ready = await Promise.all(additions.map(async item => {
            const loaded = await Promise.all(Array.from(item.querySelectorAll<HTMLImageElement>('img')).map(prepareLogoImage));
            return loaded.every(Boolean) ? item : null;
        }));
        // Append only decoded copies. Existing nodes and their order are never replaced.
        ready.forEach(item => { if (item) { track.append(item); } });
        // One logo always waits just past the edge it enters from (left in English, right in Arabic).
        offset = step > 0 ? offset / step * nextStep : (rtl ? nextStep : -nextStep);
        step = nextStep;
        width = currentWidth;
        previous = null;
        preparing = false;
        track.style.transform = `translate3d(${offset}px, 0, 0)`;
        row.classList.add('is-ready');
    };
    await fill();
    let resizing = Promise.resolve();
    const resize = () => { resizing = resizing.then(fill); };
    if (typeof ResizeObserver !== 'undefined') { new ResizeObserver(resize).observe(row); }
    else { window.addEventListener('resize', resize, { passive: true }); }
    const overLogo = (target: EventTarget | null): boolean => {
        const link = target instanceof Element ? target.closest('.logo-marquee-link') : null;
        return !!link && row.contains(link);
    };
    row.addEventListener('pointerover', event => {
        if (event.pointerType !== 'touch') { row.classList.toggle('is-hovered', overLogo(event.target)); }
    });
    row.addEventListener('pointerout', event => {
        if (event.pointerType !== 'touch') { row.classList.toggle('is-hovered', overLogo(event.relatedTarget)); }
    });
    row.addEventListener('pointerleave', () => row.classList.remove('is-hovered'));
    const tick = (time: number) => {
        if (!row.isConnected) { return; }
        const delta = previous === null ? 0 : Math.min(Math.max(time - previous, 0), 50) / 1000;
        previous = time;
        if (step > 0 && !preparing && !reduced() && !row.classList.contains('is-hovered') && !row.matches(':focus-within')) {
            offset += (rtl ? -1 : 1) * speed * delta;
            while (rtl && offset <= 0) {
                track.append(track.firstElementChild!);
                offset += step;
            }
            while (!rtl && offset >= 0) {
                track.prepend(track.lastElementChild!);
                offset -= step;
            }
            track.style.transform = `translate3d(${offset}px, 0, 0)`;
        }
        requestAnimationFrame(tick);
    };
    return () => {
        if (reduced()) { return; }
        // The logos wait just past the row's edge, then slide in once the row is on screen and
        // carry on at marquee speed: they are never seen standing still before moving.
        const resting = offset;
        // Measured, not assumed: in Arabic the strip starts at the row's right edge.
        const rowBox = row.getBoundingClientRect();
        const trackBox = track.getBoundingClientRect();
        const hidden = rtl ? resting + (rowBox.right - trackBox.left) + 1 : resting - (trackBox.right - rowBox.left) - 1;
        // Without measurable positions (no layout yet), the row simply starts moving where it is.
        if (!Number.isFinite(hidden)) { requestAnimationFrame(tick); return; }
        offset = hidden;
        track.style.transform = `translate3d(${offset}px, 0, 0)`;
        const enter = () => {
            let begun: number | null = null;
            const duration = 1600;
            const slide = (time: number) => {
                begun ??= time;
                const progress = Math.min((time - begun) / duration, 1);
                offset = hidden + (resting - hidden) * (1 - (1 - progress) ** 3);
                track.style.transform = `translate3d(${offset}px, 0, 0)`;
                if (progress < 1) { requestAnimationFrame(slide); return; }
                previous = null;
                requestAnimationFrame(tick);
            };
            requestAnimationFrame(slide);
        };
        if (!('IntersectionObserver' in window)) { enter(); return; }
        const watcher = new IntersectionObserver((entries) => {
            if (entries.some(entry => entry.isIntersecting)) { watcher.disconnect(); enter(); }
        }, { threshold: 0.2 });
        watcher.observe(row);
    };
}
