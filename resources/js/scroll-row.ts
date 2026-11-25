/**
 * Horizontal menus that scroll on small screens ([data-scroll-row] around a [data-scroll-track]):
 * the open page is brought into view, and a faded edge with an arrow shows on each side that
 * still has items, so it is clear the row scrolls. Tapping an arrow scrolls the row.
 */
export function enhanceScrollRows(): void {
    document.querySelectorAll<HTMLElement>('[data-scroll-row]').forEach((wrap) => {
        const track = wrap.querySelector<HTMLElement>('[data-scroll-track]');
        if (!track) {
            return;
        }
        const rtl = getComputedStyle(track).direction === 'rtl';

        // Distance scrolled from the start edge, the same in both directions.
        const fromStart = () => Math.abs(track.scrollLeft);
        const update = () => {
            const max = track.scrollWidth - track.clientWidth;
            wrap.toggleAttribute('data-more-start', fromStart() > 4);
            wrap.toggleAttribute('data-more-end', max - fromStart() > 4);
        };

        const active = track.querySelector<HTMLElement>('[aria-current="page"]');
        if (active) {
            const trackBox = track.getBoundingClientRect();
            const box = active.getBoundingClientRect();
            const shift = box.left + box.width / 2 - (trackBox.left + trackBox.width / 2);
            track.scrollBy({ left: shift, behavior: 'auto' });
        }

        wrap.querySelectorAll<HTMLButtonElement>('[data-scroll-to]').forEach((button) => {
            button.addEventListener('click', () => {
                const towardsEnd = button.dataset.scrollTo === 'end';
                const step = track.clientWidth * 0.7;
                // In right-to-left pages the end is to the left.
                track.scrollBy({ left: (towardsEnd !== rtl ? 1 : -1) * step, behavior: 'smooth' });
            });
        });

        track.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update, { passive: true });
        update();
    });
}
