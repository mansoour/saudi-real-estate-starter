/** A single decoded logo follows scroll between two reserved, locale-aware slots. */
export async function startHeroLogo(): Promise<void> {
    const source = document.querySelector<HTMLElement>('[data-logo-source]');
    const target = document.querySelector<HTMLElement>('[data-logo-target]');
    const hero = source?.closest<HTMLElement>('[data-logo-hero]');
    if (!source || !target || !hero || source.dataset.scroll !== '1') return;

    const motion = matchMedia('(prefers-reduced-motion: reduce)');
    if (motion.matches) return;
    const floating = source.cloneNode(true) as HTMLElement;
    floating.removeAttribute('data-logo-source');
    floating.className = 'brand-transfer-slot brand-transfer-floating';
    floating.setAttribute('aria-hidden', 'true');
    floating.style.visibility = 'hidden';
    document.body.append(floating);
    try {
        await Promise.all(Array.from(floating.querySelectorAll('img')).map(image => image.decode()));
    } catch {
        floating.remove();
        return;
    }
    if (!source.isConnected || !target.isConnected) {
        floating.remove();
        return;
    }

    let sourceBox = source.getBoundingClientRect();
    let targetBox = target.getBoundingClientRect();
    let sourceTop = 0;
    let targetTop = 0;
    let start = 0;
    let end = 0;
    let frame = 0;
    const trigger = Number(source.dataset.trigger ?? 80) / 100;
    const blur = Number(source.dataset.blur ?? 6);

    const render = (): void => {
        frame = 0;
        if (motion.matches || sourceBox.width === 0 || targetBox.width === 0) {
            source.style.visibility = '';
            target.style.visibility = '';
            floating.style.visibility = 'hidden';
            return;
        }
        const progress = Math.max(0, Math.min(1, (window.scrollY - start) / (end - start)));
        source.style.visibility = progress === 0 ? '' : 'hidden';
        target.style.visibility = progress === 1 ? '' : 'hidden';
        floating.style.visibility = progress > 0 && progress < 1 ? 'visible' : 'hidden';
        const eased = progress * progress * (3 - 2 * progress);
        const scale = 1 + (targetBox.width / sourceBox.width - 1) * eased;
        const x = sourceBox.left + (targetBox.left - sourceBox.left) * eased;
        const y = sourceTop + (targetTop - sourceTop) * eased - window.scrollY;
        floating.style.transform = `translate3d(${x}px, ${y}px, 0) scale(${scale})`;
        floating.style.filter = `blur(${Math.sin(Math.PI * progress) * blur}px)`;
    };
    const schedule = (): void => {
        if (!frame) frame = requestAnimationFrame(render);
    };
    const measure = (): void => {
        sourceBox = source.getBoundingClientRect();
        targetBox = target.getBoundingClientRect();
        sourceTop = sourceBox.top + window.scrollY;
        targetTop = targetBox.top + window.scrollY;
        const heroBox = hero.getBoundingClientRect();
        start = Math.max(0, heroBox.bottom + window.scrollY - window.innerHeight * trigger);
        // Tall mobile heroes can scroll the source away before the lower edge reaches the trigger.
        if (window.innerWidth < 1024) {
            start = Math.min(start, Math.max(0, sourceTop - window.innerHeight * 0.2));
        }
        end = Math.max(start + 1, targetTop + targetBox.height / 2 - window.innerHeight * 0.35);
        floating.style.width = `${sourceBox.width}px`;
        floating.style.height = `${sourceBox.height}px`;
        schedule();
    };

    window.addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', measure, { passive: true });
    window.addEventListener('load', measure, { once: true });
    source.closest('.hero-enter')?.addEventListener('animationend', measure, { once: true });
    motion.addEventListener('change', schedule);
    if (typeof ResizeObserver !== 'undefined') {
        const observer = new ResizeObserver(measure);
        observer.observe(hero);
        observer.observe(target.parentElement!);
    }
    void document.fonts?.ready.then(measure);
    measure();
}
