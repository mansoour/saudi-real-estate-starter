/**
 * The home page cities (in the sister store's preparation-steps format): one step is open at a time, chosen by the scroll. On wide screens the
 * section holds still while the page scrolls through its track, and each share of the track opens the next
 * step in the row; on small screens the steps pile up like a deck (each sticks under the one before) and the
 * one on top, the last to reach the upper half of the screen, opens. Focusing or tapping a card opens it too.
 * On wide screens pointing at a step opens it for as long as the pointer stays; leaving the row returns to
 * the step the scroll chose.
 */
export function stepCards() {
    return {
        open: 0,
        hovered: null as number | null,
        /** The step shown open: the one pointed at, else the one the scroll chose. */
        shown(): number {
            return this.hovered ?? this.open;
        },
        hover(index: number | null): void {
            this.hovered = index !== null && window.matchMedia('(min-width: 1024px) and (hover: hover)').matches ? index : null;
        },
        init(): void {
            const root = (this as unknown as { $el: HTMLElement }).$el;
            const stacked = window.matchMedia('(max-width: 1023px)');
            let queued = false;
            const pick = () => {
                queued = false;
                const cards = root.querySelectorAll<HTMLElement>('[data-step-card]');
                if (!stacked.matches) {
                    const track = root.querySelector<HTMLElement>('[data-step-track]');
                    if (!track || cards.length === 0) {
                        return;
                    }
                    const box = track.getBoundingClientRect();
                    const range = Math.max(1, box.height - window.innerHeight);
                    const progress = Math.min(1, Math.max(0, -box.top / range));
                    this.open = Math.min(cards.length - 1, Math.floor(progress * cards.length));

                    return;
                }
                const line = window.innerHeight * 0.55;
                let top = 0;
                cards.forEach((card, index) => {
                    if (card.getBoundingClientRect().top <= line) {
                        top = index;
                    }
                });
                this.open = top;
            };
            const queue = () => {
                if (!queued) {
                    queued = true;
                    window.requestAnimationFrame(pick);
                }
            };
            window.addEventListener('scroll', queue, { passive: true });
            window.addEventListener('resize', queue);
            queue();
        },
    };
}
