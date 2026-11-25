const phoneWidth = '(max-width: 639px)';
const typingFields = 'input:not([type="checkbox"], [type="radio"], [type="button"], [type="submit"], [type="reset"], [type="range"], [type="color"], [type="file"], [type="image"]), textarea, select, [contenteditable="true"]';

/**
 * When the floating WhatsApp button and verification badge show; the CSS hides them. On a page that
 * marks its hero (`data-floating-after`, the homepage) they wait until it has been scrolled past. On
 * phones they also step aside while the page scrolls down (reading) or a field is typed in, and come
 * back on the way up and at the end of the page. The WhatsApp heartbeat plays the first time only.
 */
export function startFloatingActions(): () => void {
    const body = document.body;
    const isPhone = () => window.matchMedia?.(phoneWidth).matches ?? false;
    let lastY = window.scrollY;
    let goingDown = false;
    let typing = false;
    let queued = 0;

    function update(): void {
        queued = 0;
        const y = window.scrollY;
        if (Math.abs(y - lastY) > 8) {
            goingDown = y > lastY;
            lastY = y;
        }
        const hero = document.querySelector<HTMLElement>('[data-floating-after]');
        body.toggleAttribute('data-floating-past', !hero || hero.getBoundingClientRect().bottom < 80);
        const atEnd = window.innerHeight + y >= document.documentElement.scrollHeight - 160;
        body.toggleAttribute('data-floating-hidden', isPhone() && (typing || (goingDown && y > 120 && !atEnd)));
    }

    function queue(): void {
        queued ||= window.requestAnimationFrame(update);
    }

    function onFocusIn(event: FocusEvent): void {
        typing = event.target instanceof Element && event.target.matches(typingFields);
        update();
    }

    function onFocusOut(): void {
        typing = false;
        queue();
    }

    function onAnimationEnd(event: AnimationEvent): void {
        if (event.animationName === 'whatsapp-beat') {
            body.setAttribute('data-floating-seen', '');
        }
    }

    window.addEventListener('scroll', queue, { passive: true });
    window.addEventListener('resize', queue);
    document.addEventListener('focusin', onFocusIn);
    document.addEventListener('focusout', onFocusOut);
    document.addEventListener('animationend', onAnimationEnd);
    update();

    return () => {
        window.cancelAnimationFrame(queued);
        window.removeEventListener('scroll', queue);
        window.removeEventListener('resize', queue);
        document.removeEventListener('focusin', onFocusIn);
        document.removeEventListener('focusout', onFocusOut);
        document.removeEventListener('animationend', onAnimationEnd);
        ['data-floating-past', 'data-floating-hidden', 'data-floating-seen'].forEach((name) => body.removeAttribute(name));
    };
}
