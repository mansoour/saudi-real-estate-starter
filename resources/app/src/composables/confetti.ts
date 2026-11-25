/**
 * A short confetti burst from two cannons at the bottom corners, drawn with plain elements
 * (no library). Nothing happens when the member prefers reduced motion.
 */
const COLOURS = ['#bdfb60', '#183d32', '#84cc16', '#facc15', '#f97316', '#38bdf8', '#ffffff'];

export function fireConfetti(pieces = 140): void {
    if (typeof window === 'undefined' || typeof Element.prototype.animate !== 'function' || window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    const layer = document.createElement('div');
    layer.setAttribute('aria-hidden', 'true');
    layer.style.cssText = 'position:fixed;inset:0;pointer-events:none;overflow:hidden;z-index:9999';
    document.body.append(layer);

    const width = window.innerWidth;
    const height = window.innerHeight;
    let longest = 0;

    for (let i = 0; i < pieces; i++) {
        const fromLeft = i % 2 === 0;
        const piece = document.createElement('span');
        const size = 6 + Math.random() * 7;
        piece.style.cssText = `position:absolute;bottom:-12px;${fromLeft ? 'left' : 'right'}:-12px;width:${size}px;height:${size * (0.4 + Math.random() * 0.8)}px;background:${COLOURS[i % COLOURS.length]};border-radius:${Math.random() > 0.6 ? '9999px' : '2px'};will-change:transform,opacity`;
        layer.append(piece);

        // Up and inwards from the corner, then falling with a little drift and spin.
        const across = (0.25 + Math.random() * 0.55) * width * (fromLeft ? 1 : -1);
        const up = -(0.45 + Math.random() * 0.5) * height;
        const drift = (Math.random() - 0.5) * 160;
        const spin = (Math.random() - 0.5) * 1440;
        const duration = 1800 + Math.random() * 1400;
        const delay = Math.random() * 250;
        longest = Math.max(longest, duration + delay);

        piece.animate([
            { transform: 'translate(0, 0) rotate(0deg)', opacity: 1 },
            { transform: `translate(${across}px, ${up}px) rotate(${spin / 2}deg)`, opacity: 1, offset: 0.45 },
            { transform: `translate(${across + drift}px, ${up + height * 0.55}px) rotate(${spin}deg)`, opacity: 0 },
        ], { duration, delay, easing: 'cubic-bezier(0.15, 0.7, 0.4, 1)', fill: 'forwards' });
    }

    window.setTimeout(() => layer.remove(), longest + 200);
}
