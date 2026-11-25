/**
 * Admin → Studio designer: draws a social media picture on a canvas from a template (a set of
 * settings: where the words sit, the background and photo, shapes, badge, how the details are laid
 * out, the footer…) and the words beside it. The browser joins Arabic letters and lays them out
 * right to left in the site's own fonts. The picture is downloaded, saved with its idea, or its
 * settings saved as the template's default. On Studio → Templates it draws a preview of each template.
 */
type Locale = 'ar' | 'en';

interface Slide {
    badge: string;
    headline: string;
    lines: string[];
}

interface Design {
    badge: string;
    tagline: string;
    headline: string;
    number?: string;
    lines: string[];
    slides: Slide[];
    photo: string | null;
    logo: string | null;
}

interface Settings {
    layout: 'bottom' | 'top' | 'center' | 'card' | 'split' | 'framed';
    align: 'start' | 'center' | 'end';
    background: 'photo' | 'primary' | 'cream' | 'accent';
    overlay: number;
    photo_style: 'color' | 'mono' | 'duotone';
    frame_shape: 'rounded' | 'pill' | 'oval' | 'arch' | 'circle';
    frame_position: 'top' | 'end' | 'middle';
    frame_size: number;
    frame_line: boolean;
    card_color: 'cream' | 'white' | 'primary';
    shapes: 'arcs' | 'curves' | 'dots' | 'burst' | 'blocks' | 'ribbon' | 'swoosh' | 'glow' | 'grid' | 'rings' | 'rays' | 'tape' | 'barcode' | 'quote' | 'glyph' | 'none';
    shape_color: 'auto' | 'primary' | 'accent' | 'cream';
    shape_opacity: number;
    shape_corner: 'top-end' | 'top-start' | 'bottom-end' | 'bottom-start';
    shape_direction: 'along' | 'down';
    shape_flip: boolean;
    logo_position: 'top-start' | 'top-end' | 'top-center' | 'hidden';
    logo_background: boolean;
    badge: boolean;
    badge_position: 'top' | 'above_headline' | 'above_card';
    badge_style: 'pill' | 'outline' | 'sticker' | 'label';
    number_style: 'none' | 'big' | 'box';
    headline_size: 'm' | 'l' | 'xl' | 'xxl';
    headline_color: 'text' | 'accent';
    emphasis: 'none' | 'pill' | 'box' | 'color' | 'underline' | 'circle';
    text_color: 'light' | 'dark';
    details: boolean;
    lines_style: 'plain' | 'numbered' | 'checklist' | 'pills' | 'markers' | 'bubbles' | 'facts' | 'dates' | 'circles' | 'stack';
    button: boolean;
    arrow: 'none' | 'corner' | 'line';
    footer: 'classic' | 'social' | 'corners' | 'none';
    second_logo: boolean;
    tagline: boolean;
    site: boolean;
}

interface Config {
    id: number | string;
    defaults: Record<Locale, Design>;
    brand: { primary: string; accent: string; cream: string; logo: Record<Locale, string | null>; icons: Record<string, string> };
    sizes: Record<string, [number, number]>;
    templates: Record<string, Settings>;
    template: string;
    site: string;
    handle: string;
    button: Record<Locale, string>;
    samples?: Record<Locale, Record<string, string[]>>;
    saveUrl: string | null;
    templateUrl: string;
    /** The largest picture the server takes, in bytes (the designer page only). */
    maxUpload?: number;
    /** What saving says beside the buttons (the designer page only). */
    messages?: Record<SaveMessage, string>;
}

type SaveMessage = 'saving' | 'saved' | 'save_failed' | 'too_large' | 'session_expired' | 'offline' | 'unexportable' | 'saving_default' | 'saved_default' | 'default_failed';

interface State {
    locale: Locale;
    size: string;
    badge: string;
    headline: string;
    number: string;
    lines: string[];
    tagline: string;
    usePhoto: boolean;
    /** The staff's own photo for this picture, instead of the idea's. */
    photo: string | null;
    zoom: number;
    focusX: number;
    focusY: number;
    settings: Settings;
}

/** A saved picture's design, kept with it to edit it later (StudioController::savedDesign()). */
interface SavedDesign {
    locale: Locale;
    size: string;
    slide: number;
    template: string;
    badge: string;
    headline: string;
    number: string;
    lines: string;
    tagline: string;
    use_photo: boolean;
    own_photo: boolean;
    zoom: number;
    x: number;
    y: number;
    settings: Partial<Settings>;
}

interface Box { x: number; y: number; w: number; h: number }

interface Run { text: string; marked: boolean; width: number }

interface Block { height: number; draw: (y: number) => void }

type Picture = HTMLImageElement | HTMLCanvasElement;

const FONTS: Record<Locale, string> = {
    ar: '"Site IBM Plex Sans Arabic", "Site Inter", sans-serif',
    en: '"Site Inter Tight", "Site Inter", sans-serif',
};
const HEADLINE: Record<Settings['headline_size'], number> = { m: 66, l: 82, xl: 100, xxl: 128 };
/** The accounts in the social footer, all @example. */
const SOCIAL = ['x', 'instagram', 'tiktok', 'snapchat', 'youtube', 'telegram', 'linkedin'];

const images = new Map<string, Promise<HTMLImageElement | null>>();

/**
 * The site's own files at this page's address: the same file under another form of the site's address
 * (www, http) would come from another origin and stop the picture from being saved.
 */
function sameSite(url: string): string {
    if (url.startsWith('data:') || url.startsWith('blob:')) return url;
    try {
        const parsed = new URL(url, window.location.href);
        const host = (name: string) => name.replace(/^www\./, '');

        return parsed.origin !== window.location.origin && host(parsed.hostname) === host(window.location.hostname) ? parsed.pathname + parsed.search : url;
    } catch {
        return url;
    }
}

function load(url: string | null | undefined): Promise<HTMLImageElement | null> {
    if (!url) return Promise.resolve(null);
    url = sameSite(url);
    if (!images.has(url)) {
        images.set(url, new Promise((resolve) => {
            const image = new Image();
            image.onload = () => resolve(image);
            image.onerror = () => resolve(null);
            image.src = url;
        }));
    }

    return images.get(url)!;
}

/** An icon's SVG in a colour, as an image to draw. */
function icon(svg: string | undefined, color: string): Promise<HTMLImageElement | null> {
    return svg ? load(`data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg.replace(/currentColor/g, color))}`) : Promise.resolve(null);
}

function channels(hex: string): [number, number, number] {
    const value = hex.replace('#', '');

    return [0, 2, 4].map((at) => parseInt(value.slice(at, at + 2), 16)) as [number, number, number];
}

function rgba(hex: string, alpha: number): string {
    const [r, g, b] = channels(hex);

    return `rgba(${r}, ${g}, ${b}, ${alpha})`;
}

function wrap(context: CanvasRenderingContext2D, text: string, width: number): string[] {
    const lines: string[] = [];
    let line = '';
    for (const word of text.split(/\s+/).filter(Boolean)) {
        const next = line ? `${line} ${word}` : word;
        if (line && context.measureText(next).width > width) {
            lines.push(line);
            line = word;
        } else {
            line = next;
        }
    }
    if (line) lines.push(line);

    return lines;
}

/** The words of a headline, those between *stars* marked to be highlighted. */
function words(text: string): { word: string; marked: boolean }[] {
    return text.split('*').flatMap((part, index) => part.split(/\s+/).filter(Boolean).map((word) => ({ word, marked: index % 2 === 1 })));
}

/**
 * Marked words wrapped into lines of runs: neighbouring words with the same mark are drawn
 * together, so words in another language keep their order. `extra` is the room a highlight adds.
 */
function wrapRuns(context: CanvasRenderingContext2D, list: { word: string; marked: boolean }[], width: number, extra: number): Run[][] {
    const measure = (items: typeof list): number => context.measureText(items.map((item) => item.word).join(' ')).width + (items.some((item) => item.marked) ? extra : 0);
    const lines: (typeof list)[] = [];
    let line: typeof list = [];
    for (const item of list) {
        const next = [...line, item];
        if (line.length && measure(next) > width) {
            lines.push(line);
            line = [item];
        } else {
            line = next;
        }
    }
    if (line.length) lines.push(line);

    return lines.map((items) => {
        const runs: Run[] = [];
        for (const item of items) {
            const last = runs[runs.length - 1];
            if (last && last.marked === item.marked) last.text += ` ${item.word}`;
            else runs.push({ text: item.word, marked: item.marked, width: 0 });
        }
        for (const run of runs) run.width = context.measureText(run.text).width + (run.marked ? extra : 0);

        return runs;
    });
}

function dimensions(image: Picture): [number, number] {
    return image instanceof HTMLImageElement ? [image.naturalWidth, image.naturalHeight] : [image.width, image.height];
}

/** The photo filling the box, zoomed and moved to the chosen point. */
function cover(context: CanvasRenderingContext2D, image: Picture, box: Box, zoom = 1, focusX = 0.5, focusY = 0.5): void {
    const [width, height] = dimensions(image);
    const scale = Math.max(box.w / width, box.h / height) * zoom;
    const w = width * scale;
    const h = height * scale;
    context.save();
    context.beginPath();
    context.rect(box.x, box.y, box.w, box.h);
    context.clip();
    context.drawImage(image, box.x + (box.w - w) * focusX, box.y + (box.h - h) * focusY, w, h);
    context.restore();
}

const toned = new Map<string, Picture>();

/** The photo in black and white, or in the site's own tones; as it is when its pixels can't be read. */
function tone(image: HTMLImageElement, style: Settings['photo_style'], dark: string, light: string): Picture {
    if (style === 'color') return image;
    const key = `${image.src}|${style}|${dark}|${light}`;
    const known = toned.get(key);
    if (known) return known;
    const scale = Math.min(1, 1600 / Math.max(image.naturalWidth, image.naturalHeight));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
    canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
    const context = canvas.getContext('2d')!;
    context.drawImage(image, 0, 0, canvas.width, canvas.height);
    try {
        const pixels = context.getImageData(0, 0, canvas.width, canvas.height);
        const data = pixels.data;
        const [from, to] = [channels(dark), channels(light)];
        for (let at = 0; at < data.length; at += 4) {
            const light = (data[at] * 0.299 + data[at + 1] * 0.587 + data[at + 2] * 0.114) / 255;
            for (let channel = 0; channel < 3; channel++) {
                data[at + channel] = style === 'mono' ? light * 255 : from[channel] + (to[channel] - from[channel]) * light;
            }
        }
        context.putImageData(pixels, 0, 0);
    } catch {
        return image;
    }
    toned.set(key, canvas);

    return canvas;
}

/** The outline of a photo frame. */
function framePath(context: CanvasRenderingContext2D, box: Box, shape: Settings['frame_shape'], unit: number): void {
    context.beginPath();
    if (shape === 'oval') {
        context.ellipse(box.x + box.w / 2, box.y + box.h / 2, box.w / 2, box.h / 2, 0, 0, Math.PI * 2);
    } else if (shape === 'circle') {
        context.arc(box.x + box.w / 2, box.y + box.h / 2, Math.min(box.w, box.h) / 2, 0, Math.PI * 2);
    } else if (shape === 'arch' && box.h > box.w / 2) {
        const radius = box.w / 2;
        context.moveTo(box.x, box.y + box.h);
        context.lineTo(box.x, box.y + radius);
        context.arc(box.x + radius, box.y + radius, radius, Math.PI, 0);
        context.lineTo(box.x + box.w, box.y + box.h);
        context.closePath();
    } else {
        context.roundRect(box.x, box.y, box.w, box.h, shape === 'pill' ? Math.min(box.w, box.h) / 2 : 32 * unit);
    }
}

/** An arrow from (x1, y) to (x2, y), its head at x2. */
function arrowLine(context: CanvasRenderingContext2D, x1: number, x2: number, y: number, head: number): void {
    const back = x2 > x1 ? -head : head;
    context.beginPath();
    context.moveTo(x1, y);
    context.lineTo(x2, y);
    context.moveTo(x2 + back, y - head);
    context.lineTo(x2, y);
    context.lineTo(x2 + back, y + head);
    context.stroke();
}

/**
 * The shapes. Most are drawn from their corner: x runs along the edge away from the corner, y into
 * the picture, and the corner (start/end follow the language), direction and flip turn that drawing.
 * The grid, the tape, the big question mark, the quote marks and the barcode are placed directly.
 */
function shapes(context: CanvasRenderingContext2D, s: Settings, box: Box, color: string, rtl: boolean, unit: number, extra: { pad: number; font: string; text: string; ink: string }): void {
    const strength = s.shape_opacity / 100;
    if (s.shapes === 'none' || strength <= 0) return;
    const [vertical, side] = s.shape_corner.split('-') as ['top' | 'bottom', 'start' | 'end'];
    const left = (side === 'start') !== rtl;
    const top = vertical === 'top';
    const ref = Math.min(box.w, box.h);
    const fill = rgba(color, Math.min(1, strength));
    context.save();
    context.beginPath();
    context.rect(box.x, box.y, box.w, box.h);
    context.clip();
    context.fillStyle = fill;
    context.strokeStyle = fill;

    if (s.shapes === 'grid') {
        const step = 54 * unit;
        context.strokeStyle = rgba(color, strength * 0.6);
        context.lineWidth = 1.5 * unit;
        context.beginPath();
        for (let x = box.x + step; x < box.x + box.w; x += step) {
            context.moveTo(x, box.y);
            context.lineTo(x, box.y + box.h);
        }
        for (let y = box.y + step; y < box.y + box.h; y += step) {
            context.moveTo(box.x, y);
            context.lineTo(box.x + box.w, y);
        }
        context.stroke();
    } else if (s.shapes === 'glyph') {
        context.font = `700 ${box.h * 0.85}px ${extra.font}`;
        context.textAlign = 'center';
        context.textBaseline = 'middle';
        context.fillText(rtl ? '؟' : '?', box.x + box.w / 2, box.y + box.h / 2);
    } else if (s.shapes === 'tape') {
        const label = `${extra.text}  •  `.repeat(16);
        const height = 74 * unit;
        const length = Math.hypot(box.w, box.h) * 1.3;
        for (const [at, angle] of [[0.27, -0.16], [0.8, 0.12]] as const) {
            context.save();
            context.translate(box.x + box.w / 2, box.y + box.h * at);
            context.rotate(rtl ? -angle : angle);
            context.fillStyle = fill;
            context.fillRect(-length / 2, -height / 2, length, height);
            context.fillStyle = extra.ink;
            context.font = `700 ${30 * unit}px ${extra.font}`;
            context.textAlign = 'center';
            context.textBaseline = 'middle';
            context.fillText(label, 0, 5 * unit);
            context.restore();
        }
    } else if (s.shapes === 'quote' || s.shapes === 'barcode') {
        const width = s.shapes === 'quote' ? 150 * unit : 210 * unit;
        const height = s.shapes === 'quote' ? 160 * unit : 58 * unit;
        const x = left ? box.x + extra.pad : box.x + box.w - extra.pad - width;
        const y = top ? box.y + extra.pad * (s.shapes === 'quote' ? 0.6 : 1) : box.y + box.h - extra.pad - height;
        if (s.shapes === 'quote') {
            context.direction = 'ltr';
            context.font = `700 ${300 * unit}px ${FONTS.en}`;
            context.textAlign = 'left';
            context.textBaseline = 'top';
            context.fillText(rtl ? '”' : '“', x, y - 40 * unit);
        } else {
            const bars = [3, 1, 2, 1, 4, 1, 1, 3, 2, 1, 1, 2, 4, 1, 2, 1, 3, 1, 1, 2, 1, 3, 2, 1, 4, 1, 1, 2];
            const step = width / bars.reduce((sum, bar) => sum + bar + 1.5, 0);
            let at = x;
            for (const bar of bars) {
                context.fillRect(at, y, bar * step, height);
                at += (bar + 1.5) * step;
            }
        }
    } else {
        const down = s.shape_direction === 'down';
        const across = left ? 1 : -1;
        const inward = top ? 1 : -1;
        const length = down ? box.h : box.w;
        const depth = down ? box.w : box.h;
        context.translate(left ? box.x : box.x + box.w, top ? box.y : box.y + box.h);
        if (down) {
            context.transform(0, inward, across, 0, 0, 0);
        } else {
            context.transform(across, 0, 0, inward, 0, 0);
        }
        context.lineCap = 'round';
        if (s.shapes === 'arcs') {
            context.strokeStyle = rgba(color, strength);
            const rings = s.shape_flip ? [[0.55, 0.01], [0.72, 0.018]] : [[0.55, 0.018], [0.72, 0.01]];
            for (const [radius, line] of rings) {
                context.lineWidth = box.w * line;
                context.beginPath();
                context.arc(0, 0, box.w * radius, 0, Math.PI * 2);
                context.stroke();
            }
        } else if (s.shapes === 'curves') {
            context.fillStyle = rgba(color, strength * 0.75);
            const [near, far] = s.shape_flip ? [1.5, 0.15] : [0.3, 1.6];
            for (const [rise, alpha] of [[0.22, 1], [0.32, 0.6]] as const) {
                context.globalAlpha = alpha;
                context.beginPath();
                context.moveTo(length, 0);
                context.bezierCurveTo(length * 0.7, depth * rise * far, length * 0.3, depth * rise * near, 0, depth * rise);
                context.lineTo(0, 0);
                context.closePath();
                context.fill();
            }
        } else if (s.shapes === 'dots') {
            context.fillStyle = rgba(color, Math.min(1, strength * 1.25));
            const step = 36 * unit;
            for (let row = 0; row < 5; row++) {
                for (let column = 0; column < 7; column++) {
                    if (s.shape_flip && column + row > 6) continue;
                    context.beginPath();
                    context.arc(step * (column + 1), step * (row + 1), 5 * unit, 0, Math.PI * 2);
                    context.fill();
                }
            }
        } else if (s.shapes === 'burst') {
            // An asterisk, or a many-pointed star when flipped.
            const radius = ref * 0.17;
            context.translate(ref * 0.27, ref * 0.27);
            context.beginPath();
            if (s.shape_flip) {
                for (let point = 0; point < 24; point++) {
                    const angle = (point / 24) * Math.PI * 2;
                    const reach = point % 2 ? radius * 0.6 : radius;
                    context.lineTo(Math.cos(angle) * reach, Math.sin(angle) * reach);
                }
                context.closePath();
            } else {
                const thickness = ref * 0.085;
                for (let arm = 0; arm < 3; arm++) {
                    const angle = (arm * Math.PI) / 3 + Math.PI / 2;
                    const [cos, sin] = [Math.cos(angle), Math.sin(angle)];
                    context.moveTo(-cos * radius - sin * thickness / 2, -sin * radius + cos * thickness / 2);
                    context.lineTo(cos * radius - sin * thickness / 2, sin * radius + cos * thickness / 2);
                    context.lineTo(cos * radius + sin * thickness / 2, sin * radius - cos * thickness / 2);
                    context.lineTo(-cos * radius + sin * thickness / 2, -sin * radius - cos * thickness / 2);
                    context.closePath();
                }
            }
            context.fill('nonzero');
        } else if (s.shapes === 'blocks') {
            const size = ref * 0.09;
            const cells = s.shape_flip ? [[0, 1], [1, 1], [1, 0], [2, 0], [3, 0], [3, 1], [4, 1]] : [[0, 0], [1, 0], [1, 1], [2, 1], [3, 1], [3, 2], [4, 2]];
            for (const [column, row] of cells) {
                context.beginPath();
                context.roundRect(ref * 0.07 + column * size, ref * 0.07 + row * size, size * 1.02, size * 1.02, size * 0.16);
                context.fill();
            }
        } else if (s.shapes === 'ribbon') {
            context.lineWidth = ref * 0.075;
            context.beginPath();
            if (s.shape_flip) {
                context.moveTo(length * 0.45, -ref * 0.05);
                context.bezierCurveTo(length * 0.5, depth * 0.35, length * 0.12, depth * 0.5, -ref * 0.05, depth * 0.62);
            } else {
                context.moveTo(length * 0.62, -ref * 0.05);
                context.bezierCurveTo(length * 0.45, depth * 0.28, length * 0.08, depth * 0.05, -ref * 0.05, depth * 0.42);
            }
            context.stroke();
        } else if (s.shapes === 'swoosh') {
            context.lineWidth = ref * (s.shape_flip ? 0.08 : 0.13);
            context.beginPath();
            context.arc(0, 0, ref * (s.shape_flip ? 0.62 : 0.45), 0, Math.PI * 2);
            context.stroke();
        } else if (s.shapes === 'glow') {
            const glow = context.createRadialGradient(length * 0.12, depth * 0.12, 0, length * 0.12, depth * 0.12, ref * 0.85);
            glow.addColorStop(0, rgba(color, strength));
            glow.addColorStop(1, rgba(color, 0));
            context.fillStyle = glow;
            context.fillRect(0, 0, length, depth);
        } else if (s.shapes === 'rings') {
            context.lineWidth = 2.5 * unit;
            const [cx, cy, radii] = s.shape_flip ? [0, 0, [0.3, 0.42, 0.54]] : [ref * 0.2, ref * 0.22, [0.12, 0.19, 0.26]];
            for (const radius of radii) {
                context.beginPath();
                context.arc(cx, cy, ref * radius, 0, Math.PI * 2);
                context.stroke();
            }
        } else if (s.shapes === 'rays') {
            const [cx, cy, count, from, to] = s.shape_flip ? [0, 0, 28, ref * 0.08, ref * 0.42] : [ref * 0.2, ref * 0.2, 18, ref * 0.06, ref * 0.16];
            context.lineWidth = (s.shape_flip ? 9 : 7) * unit;
            context.beginPath();
            for (let ray = 0; ray < count; ray++) {
                const angle = (ray / count) * Math.PI * 2;
                context.moveTo(cx + Math.cos(angle) * from, cy + Math.sin(angle) * from);
                context.lineTo(cx + Math.cos(angle) * to, cy + Math.sin(angle) * to);
            }
            context.stroke();
        }
    }
    context.restore();
}

/** The latest drawing asked for: an older one still waiting for its pictures or fonts gives way to it. */
let latest = 0;

async function draw(canvas: HTMLCanvasElement, config: Config, state: State): Promise<void> {
    const ticket = ++latest;
    const [W, H] = config.sizes[state.size] ?? [1080, 1080];
    const s = state.settings;
    const design = config.defaults[state.locale];
    const rtl = state.locale === 'ar';
    const font = FONTS[state.locale];
    const { primary, accent, cream } = config.brand;
    const framed = s.layout === 'framed';
    const split = s.layout === 'split';

    // What things sit on: dark (forest, or a shaded photo), light (cream or white) or lime.
    const surfaces: Record<Settings['background'], string> = { photo: primary, primary, cream, accent };
    const surface = surfaces[s.background];
    const kindOf = (color: string): 'dark' | 'light' | 'accent' => color === accent ? 'accent' : color === primary ? 'dark' : 'light';
    const backKind = kindOf(surface);
    const cardColor = { cream, white: '#FFFFFF', primary }[s.card_color];
    const kind = s.layout === 'card' ? kindOf(cardColor) : backKind;
    const dark = s.text_color === 'dark';
    const ink = { headline: dark ? primary : '#FFFFFF', details: dark ? rgba(primary, 0.85) : rgba(cream, 0.9), muted: dark ? rgba(primary, 0.6) : rgba(cream, 0.65), line: dark ? primary : cream };
    // Highlights: a lime pill with forest words, or forest with lime words on lime.
    const em = kind === 'accent' ? { bg: primary, ink: accent, marker: cream } : { bg: accent, ink: primary, marker: accent };
    const strong = kind === 'dark' ? accent : primary;
    const headlineColor = s.headline_color === 'accent' && kind === 'dark' ? accent : ink.headline;
    const backInk = backKind === 'dark' ? cream : primary;
    const shapeColor = s.shape_color === 'auto' ? (backKind === 'dark' ? accent : primary) : { primary, accent, cream }[s.shape_color];
    const bar = backKind === 'dark' ? { fill: cream, ink: primary } : { fill: primary, ink: cream };

    const [original, logo, mark, globe, ...icons] = await Promise.all([
        state.usePhoto ? load(state.photo ?? design.photo) : Promise.resolve(null),
        s.second_logo && s.footer === 'classic' ? load(design.logo) : Promise.resolve(null),
        s.logo_position === 'hidden' ? Promise.resolve(null) : load(config.brand.logo[state.locale] ?? config.brand.logo.ar),
        ...(s.footer === 'social' ? ['globe', ...SOCIAL] : []).map((name) => icon(config.brand.icons[name], bar.ink)),
    ]);
    await Promise.all([document.fonts.load(`700 48px ${font}`), document.fonts.load(`400 32px ${font}`), document.fonts.load(`700 48px ${FONTS.en}`)]).catch(() => undefined);
    if (ticket !== latest) return;
    const photo = original ? tone(original, s.photo_style, primary, cream) : null;
    const zoom = state.zoom / 100;
    const [focusX, focusY] = [state.focusX / 100, state.focusY / 100];

    canvas.width = W;
    canvas.height = H;
    const context = canvas.getContext('2d')!;
    context.direction = rtl ? 'rtl' : 'ltr';
    context.textBaseline = 'top';
    const unit = Math.min(W, H) / 1080;
    const pad = Math.round(Math.min(W, H) * 0.07);
    /** Text drawn from its left edge (whatever the language), or centred on x. */
    const say = (text: string, x: number, y: number, align: CanvasTextAlign = 'left'): void => {
        context.textAlign = align;
        context.fillText(text, x, y);
    };

    // The background: plain, the photo under a shade, or half photo and half panel (split).
    let content: Box = { x: 0, y: 0, w: W, h: H };
    context.fillStyle = surface;
    context.fillRect(0, 0, W, H);
    if (split) {
        const wide = W > H;
        const photoBox: Box = wide ? { x: rtl ? 0 : W / 2, y: 0, w: W / 2, h: H } : { x: 0, y: 0, w: W, h: H * 0.4 };
        content = wide ? { x: rtl ? W / 2 : 0, y: 0, w: W / 2, h: H } : { x: 0, y: H * 0.4, w: W, h: H * 0.6 };
        if (photo) {
            cover(context, photo, photoBox, zoom, focusX, focusY);
        } else {
            context.fillStyle = rgba(accent, 0.25);
            context.fillRect(photoBox.x, photoBox.y, photoBox.w, photoBox.h);
        }
    } else if (!framed && s.background === 'photo' && photo) {
        cover(context, photo, content, zoom, focusX, focusY);
        const strength = s.overlay / 100;
        if (strength > 0) {
            const shade = context.createLinearGradient(0, s.layout === 'top' ? H : 0, 0, s.layout === 'top' ? 0 : H);
            const even = s.layout === 'center' || s.layout === 'card';
            shade.addColorStop(0, rgba(primary, strength * (even ? 0.85 : 0.45)));
            shade.addColorStop(0.5, rgba(primary, strength * (even ? 0.85 : 0.7)));
            shade.addColorStop(1, rgba(primary, strength * (even ? 0.85 : 1)));
            context.fillStyle = shade;
            context.fillRect(0, 0, W, H);
        }
    }
    shapes(context, s, content, shapeColor, rtl, unit, { pad, font, text: state.badge || config.site, ink: shapeColor === primary ? cream : primary });
    if (s.frame_line) {
        context.strokeStyle = rgba(backInk, 0.5);
        context.lineWidth = 2 * unit;
        context.strokeRect(pad * 0.45, pad * 0.45, W - pad * 0.9, H - pad * 0.9);
    }

    const inner: Box = { x: content.x + pad, y: content.y + pad, w: content.w - pad * 2, h: content.h - pad * 2 };
    const centred = s.align === 'center';
    const along = (width: number, position: 'start' | 'end' | 'center'): number => position === 'center'
        ? inner.x + (inner.w - width) / 2
        : (position === 'start') !== rtl ? inner.x : inner.x + inner.w - width;

    // Top: the site logo (as it is, or on a cream card), a small label and an arrow on the other side,
    // and the badge under the logo. In a split picture taller than wide the logo sits on the photo.
    let top = inner.y;
    const logoOnPhoto = split && W <= H;
    const logoTop = logoOnPhoto ? pad : top;
    if (mark) {
        const markHeight = 64 * unit;
        const markWidth = (mark.naturalWidth / mark.naturalHeight) * markHeight;
        const card = s.logo_background ? 18 * unit : 0;
        const boxWidth = markWidth + card * 2;
        const boxHeight = markHeight + (card ? 28 * unit : 0);
        const position = s.logo_position === 'top-center' ? 'center' : s.logo_position === 'top-end' ? 'end' : 'start';
        const x = along(boxWidth, position);
        if (s.logo_background) {
            context.fillStyle = cream;
            context.beginPath();
            context.roundRect(x, logoTop, boxWidth, boxHeight, 18 * unit);
            context.fill();
        }
        context.drawImage(mark, x + card, logoTop + (card ? 14 * unit : 0), markWidth, markHeight);
        if (!logoOnPhoto) top += boxHeight + 28 * unit;
    }
    const otherSide = s.logo_position === 'top-end' ? 'start' : 'end';
    let sideTop = logoTop + 18 * unit;
    if (s.badge && state.badge && s.badge_style === 'label') {
        context.font = `600 ${26 * unit}px ${font}`;
        context.fillStyle = backKind === 'dark' ? rgba(cream, 0.75) : rgba(primary, 0.7);
        const label = state.locale === 'en' ? state.badge.toUpperCase() : state.badge;
        // Beside the logo, or under it when the logo is centred.
        if (s.logo_position === 'top-center') {
            say(label, along(context.measureText(label).width, 'center'), top);
            top += 26 * unit + 28 * unit;
        } else {
            say(label, along(context.measureText(label).width, otherSide), sideTop);
            sideTop += 26 * unit + 22 * unit;
        }
    }
    if (s.arrow === 'corner') {
        const size = 64 * unit;
        const x = along(size, otherSide) + size / 2;
        const y = sideTop + size / 2 - (sideTop === logoTop + 18 * unit ? 18 * unit : 0);
        const reach = size * 0.17;
        const forward = rtl ? -1 : 1;
        context.strokeStyle = backInk;
        context.lineWidth = 2.5 * unit;
        context.beginPath();
        context.arc(x, y, size / 2, 0, Math.PI * 2);
        context.moveTo(x - reach * forward, y + reach);
        context.lineTo(x + reach * forward, y - reach);
        context.moveTo(x + reach * forward - reach * 1.1 * forward, y - reach);
        context.lineTo(x + reach * forward, y - reach);
        context.lineTo(x + reach * forward, y - reach + reach * 1.1);
        context.stroke();
    }
    const badgeHeight = 68 * unit;
    const drawBadge = (x: number, y: number, width: number): void => {
        context.font = `700 ${34 * unit}px ${font}`;
        context.save();
        if (s.badge_style === 'sticker') {
            context.translate(x + width / 2, y + badgeHeight / 2);
            context.rotate(rtl ? 0.05 : -0.05);
            context.translate(-(x + width / 2), -(y + badgeHeight / 2));
        }
        context.beginPath();
        context.roundRect(x, y, width, badgeHeight, s.badge_style === 'sticker' ? 8 * unit : badgeHeight / 2);
        if (s.badge_style === 'outline') {
            context.strokeStyle = ink.line;
            context.lineWidth = 2.5 * unit;
            context.stroke();
            context.fillStyle = ink.line;
        } else {
            context.fillStyle = em.bg;
            context.fill();
            context.fillStyle = em.ink;
        }
        say(state.badge, x + width / 2, y + (badgeHeight - 34 * unit) / 2 - 2 * unit, 'center');
        context.restore();
    };
    const badgeWidth = (): number => {
        context.font = `700 ${34 * unit}px ${font}`;

        return context.measureText(state.badge).width + 56 * unit;
    };
    const hasBadge = s.badge && state.badge !== '' && s.badge_style !== 'label';
    if (hasBadge && s.badge_position === 'top') {
        drawBadge(along(badgeWidth(), s.align), top, badgeWidth());
        top += badgeHeight + 28 * unit;
    }

    // Foot: example.com and the muted line with a partner logo (classic), a bar with the
    // site and the social accounts, or small words in the bottom corners.
    // A partner logo sits across from the words.
    const logoSide = s.align === 'end' ? 'start' : 'end';
    const footer: string[] = s.footer === 'classic' ? [s.site ? config.site : '', s.tagline ? state.tagline : ''].filter(Boolean) : [];
    const logoCard = logo ? 130 * unit : 0;
    const footHeight = s.footer === 'classic' ? Math.max(footer.length ? 44 * unit + (footer.length - 1) * 38 * unit : 0, logoCard)
        : s.footer === 'social' ? 76 * unit : s.footer === 'corners' ? 44 * unit : 0;
    const footTop = inner.y + inner.h - footHeight;
    if (s.footer === 'classic') {
        if (s.background === 'photo' && photo && !split && !framed) {
            const shade = context.createLinearGradient(0, H - pad * 4, 0, H);
            shade.addColorStop(0, rgba(primary, 0));
            shade.addColorStop(1, rgba(primary, 0.85));
            context.fillStyle = shade;
            context.fillRect(0, H - pad * 4, W, pad * 4);
        }
        const footDark = backKind !== 'dark';
        footer.forEach((line, index) => {
            const isSite = index === 0 && s.site;
            context.font = `${isSite ? 700 : 400} ${(isSite ? 34 : 28) * unit}px ${isSite ? FONTS.en : font}`;
            context.fillStyle = isSite ? (footDark ? primary : accent) : (footDark ? rgba(primary, 0.6) : rgba(cream, 0.75));
            context.save();
            if (isSite) context.direction = 'ltr';
            const width = context.measureText(line).width;
            const y = footTop + (footHeight - (44 * unit + (footer.length - 1) * 38 * unit)) / 2 + index * 40 * unit;
            say(line, along(width, s.align), y);
            context.restore();
        });
        if (logo) {
            const x = centred ? inner.x + inner.w - logoCard : along(logoCard, logoSide);
            const y = inner.y + inner.h - logoCard;
            context.fillStyle = '#FFFFFF';
            context.beginPath();
            context.roundRect(x, y, logoCard, logoCard, 22 * unit);
            context.fill();
            const room = logoCard - 28 * unit;
            const scale = Math.min(room / logo.naturalWidth, room / logo.naturalHeight);
            context.drawImage(logo, x + (logoCard - logo.naturalWidth * scale) / 2, y + (logoCard - logo.naturalHeight * scale) / 2, logo.naturalWidth * scale, logo.naturalHeight * scale);
        }
    } else if (s.footer === 'social') {
        context.fillStyle = bar.fill;
        context.beginPath();
        context.roundRect(inner.x, footTop, inner.w, footHeight, footHeight / 2);
        context.fill();
        const iconSize = 30 * unit;
        const middle = footTop + footHeight / 2;
        context.fillStyle = bar.ink;
        context.save();
        context.direction = 'ltr';
        context.font = `700 ${28 * unit}px ${FONTS.en}`;
        const siteWidth = context.measureText(config.site).width;
        const siteStart = rtl ? inner.x + inner.w - 30 * unit - iconSize - 12 * unit - siteWidth : inner.x + 30 * unit;
        if (globe) context.drawImage(globe, siteStart, middle - iconSize / 2, iconSize, iconSize);
        say(config.site, siteStart + iconSize + 12 * unit, middle - 15 * unit);
        context.font = `600 ${26 * unit}px ${FONTS.en}`;
        const handleWidth = context.measureText(config.handle).width;
        const shown = icons.filter((image): image is HTMLImageElement => image !== null);
        const iconsWidth = shown.length * (iconSize * 0.85 + 12 * unit);
        const endWidth = iconsWidth + 6 * unit + handleWidth;
        let x = rtl ? inner.x + 30 * unit : inner.x + inner.w - 30 * unit - endWidth;
        for (const image of shown) {
            context.drawImage(image, x, middle - iconSize * 0.425, iconSize * 0.85, iconSize * 0.85);
            x += iconSize * 0.85 + 12 * unit;
        }
        say(config.handle, x + 6 * unit, middle - 14 * unit);
        context.restore();
    } else if (s.footer === 'corners') {
        context.strokeStyle = rgba(backInk, 0.3);
        context.lineWidth = 1.5 * unit;
        context.beginPath();
        context.moveTo(inner.x, footTop);
        context.lineTo(inner.x + inner.w, footTop);
        context.stroke();
        context.save();
        context.direction = 'ltr';
        context.fillStyle = backInk;
        context.font = `600 ${26 * unit}px ${FONTS.en}`;
        say(config.handle, along(context.measureText(config.handle).width, 'start'), footTop + 16 * unit);
        context.font = `700 ${26 * unit}px ${FONTS.en}`;
        say(config.site, along(context.measureText(config.site).width, 'end'), footTop + 16 * unit);
        context.restore();
    }

    // The photo in its frame: across the top, small in the middle, or beside the words.
    const cardPad = s.layout === 'card' ? 44 * unit : 0;
    const badgeOverCard = hasBadge && s.badge_position === 'above_card' && s.layout === 'card';
    const room = { top: top + (badgeOverCard ? badgeHeight + 20 * unit : 0), bottom: footTop - 32 * unit - cardPad };
    let frame: Box | null = null;
    if (framed) {
        const space = room.bottom - top;
        if (s.frame_position === 'end') {
            const w = inner.w * 0.46;
            const h = space * s.frame_size / 100 + space * 0.3;
            frame = { x: rtl ? inner.x : inner.x + inner.w - w, y: top + (space - Math.min(h, space)) / 2, w, h: Math.min(h, space) };
        } else {
            const h = space * s.frame_size / 100;
            const ratio = { rounded: 1.4, pill: 1.9, oval: 0.78, arch: 0.75, circle: 1 }[s.frame_shape];
            const wide = s.frame_position === 'top' && (s.frame_shape === 'rounded' || s.frame_shape === 'pill');
            const w = wide ? inner.w : Math.min(inner.w, h * ratio);
            frame = { x: inner.x + (inner.w - w) / 2, y: top, w, h };
            room.top = top + h + 36 * unit;
        }
        context.save();
        framePath(context, frame, s.frame_shape, unit);
        context.clip();
        if (photo) {
            cover(context, photo, frame, zoom, focusX, focusY);
        } else {
            context.fillStyle = rgba(backKind === 'dark' ? accent : primary, 0.25);
            context.fillRect(frame.x, frame.y, frame.w, frame.h);
        }
        context.restore();
    }

    // Where the words go.
    const reserve = s.layout === 'bottom' && logo && !centred ? logoCard + 40 * unit : 0;
    let bx = inner.x + cardPad + ((logoSide === 'start') !== rtl ? reserve : 0);
    let bw = inner.w - cardPad * 2 - reserve;
    if (frame && s.frame_position === 'end') {
        bx = rtl ? inner.x + frame.w + 40 * unit : inner.x;
        bw = inner.w - frame.w - 40 * unit;
    }
    const flow = s.align;
    const place = (width: number, side: 'start' | 'end' | 'center'): number => side === 'center'
        ? bx + (bw - width) / 2
        : (side === 'start') !== rtl ? bx : bx + bw - width;
    const startX = (indent = 0): number => rtl ? bx + bw - indent : bx + indent;
    /** Where a line of text starts, and how it is aligned there, for the template's alignment. */
    const lineX = (): [number, CanvasTextAlign] => flow === 'center' ? [bx + bw / 2, 'center'] : flow === 'end' ? [rtl ? bx : bx + bw, 'end'] : [startX(), 'start'];
    const details = state.lines.map((line) => line.replace(/\*/g, ''));

    /** The details, laid out by the template's style. */
    const detailsBlock = (scale: number): Block => {
        const lineSize = 36 * unit * Math.max(scale, 0.75);
        const empty: Block = { height: 0, draw: () => undefined };
        if (!s.details || !details.length) return empty;
        const style = s.lines_style;
        if (style === 'numbered') {
            const indent = lineSize * 2.3;
            const gap = lineSize * 0.85;
            context.font = `500 ${lineSize}px ${font}`;
            const rows = details.map((item) => wrap(context, item, bw - indent).slice(0, 3));
            const lh = lineSize * 1.55;

            return {
                height: rows.reduce((sum, row) => sum + row.length * lh, 0) + gap * (rows.length - 1),
                draw: (y) => rows.forEach((row, index) => {
                    context.save();
                    context.direction = 'ltr';
                    context.font = `700 ${lineSize * 1.05}px ${FONTS.en}`;
                    context.fillStyle = strong;
                    const label = String(index + 1).padStart(2, '0');
                    say(label, place(context.measureText(label).width, 'start'), y);
                    context.restore();
                    context.font = `500 ${lineSize}px ${font}`;
                    context.fillStyle = ink.headline;
                    row.forEach((text, at) => say(text, startX(indent), y + at * lh, 'start'));
                    y += row.length * lh + gap;
                }),
            };
        }
        if (style === 'checklist') {
            const size = lineSize * 0.92;
            const check = 44 * unit * Math.max(scale, 0.8);
            const padX = 26 * unit;
            context.font = `500 ${size}px ${font}`;
            const rows = details.map((item) => wrap(context, item, bw - padX * 2 - check - 16 * unit).slice(0, 2));
            const heights = rows.map((row) => row.length * size * 1.35 + 30 * unit);

            return {
                height: heights.reduce((sum, h) => sum + h, 0) + 14 * unit * (rows.length - 1),
                draw: (y) => rows.forEach((row, index) => {
                    const h = heights[index];
                    context.beginPath();
                    context.roundRect(bx, y, bw, h, row.length > 1 ? 26 * unit : h / 2);
                    context.fillStyle = rgba(ink.line, 0.06);
                    context.fill();
                    context.strokeStyle = rgba(ink.line, 0.35);
                    context.lineWidth = 2 * unit;
                    context.stroke();
                    const cx = rtl ? bx + padX + check / 2 : bx + bw - padX - check / 2;
                    const cy = y + h / 2;
                    context.beginPath();
                    context.arc(cx, cy, check / 2, 0, Math.PI * 2);
                    context.fillStyle = em.bg;
                    context.fill();
                    context.strokeStyle = em.ink;
                    context.lineWidth = 4 * unit;
                    context.lineCap = 'round';
                    context.beginPath();
                    context.moveTo(cx - check * 0.22, cy);
                    context.lineTo(cx - check * 0.05, cy + check * 0.17);
                    context.lineTo(cx + check * 0.24, cy - check * 0.17);
                    context.stroke();
                    context.font = `500 ${size}px ${font}`;
                    context.fillStyle = ink.headline;
                    row.forEach((text, at) => say(text, startX(padX), y + 15 * unit + at * size * 1.35, 'start'));
                    y += h + 14 * unit;
                }),
            };
        }
        if (style === 'pills' || style === 'markers' || style === 'stack') {
            const base = lineSize * (style === 'pills' ? 1.1 : style === 'stack' ? 1.45 : 1.05);
            const weight = style === 'stack' ? 700 : 600;
            const items = (style === 'markers' ? details.flatMap((item) => {
                context.font = `${weight} ${base}px ${font}`;

                return wrap(context, item, bw - 40 * unit).slice(0, 2);
            }) : details).map((text) => {
                let size = base;
                const room = style === 'pills' ? bw - size * 1.9 : bw - 44 * unit;
                context.font = `${weight} ${size}px ${font}`;
                while (context.measureText(text).width > room && size > 18 * unit) {
                    size -= 2 * unit;
                    context.font = `${weight} ${size}px ${font}`;
                }

                return { text, size, width: context.measureText(text).width };
            });
            const heightOf = (size: number): number => size * (style === 'pills' ? 2 : style === 'markers' ? 1.8 : 1.22);
            const gap = style === 'stack' ? 0 : (style === 'pills' ? 16 : 12) * unit;

            return {
                height: items.reduce((sum, item) => sum + heightOf(item.size), 0) + gap * (items.length - 1),
                draw: (y) => items.forEach((item, index) => {
                    const h = heightOf(item.size);
                    context.font = `${weight} ${item.size}px ${font}`;
                    if (style === 'stack') {
                        context.fillStyle = index === 0 ? strong : ink.muted;
                        say(item.text, place(item.width, flow), y);
                    } else if (style === 'pills') {
                        const w = item.width + item.size * 1.9;
                        const x = place(w, flow);
                        context.beginPath();
                        context.roundRect(x, y, w, h, h / 2);
                        if (index === 1) {
                            context.fillStyle = em.bg;
                            context.fill();
                            context.fillStyle = em.ink;
                        } else {
                            context.strokeStyle = ink.line;
                            context.lineWidth = 3 * unit;
                            context.stroke();
                            context.fillStyle = ink.headline;
                        }
                        say(item.text, x + w / 2, y + (h - item.size) / 2 - item.size * 0.06, 'center');
                    } else {
                        const w = item.width + 44 * unit;
                        const x = place(w, flow);
                        context.save();
                        context.translate(x + w / 2, y + h / 2);
                        context.rotate(index % 2 ? 0.02 : -0.02);
                        context.fillStyle = em.bg;
                        context.beginPath();
                        context.roundRect(-w / 2, -h / 2, w, h, 6 * unit);
                        context.fill();
                        context.fillStyle = em.ink;
                        say(item.text, 0, -item.size / 2 - item.size * 0.06, 'center');
                        context.restore();
                    }
                    y += h + gap;
                }),
            };
        }
        if (style === 'bubbles') {
            const size = lineSize * 0.95;
            const padX = 26 * unit;
            const padY = 22 * unit;
            context.font = `400 ${size}px ${font}`;
            const bubbles = details.map((item) => {
                const rows = wrap(context, item, bw * 0.78 - padX * 2).slice(0, 3);

                return { rows, w: Math.max(...rows.map((row) => context.measureText(row).width)) + padX * 2, h: rows.length * size * 1.35 + padY * 2 };
            });
            const soft = kind === 'dark' ? { fill: rgba(cream, 0.14), ink: cream } : { fill: rgba(primary, 0.08), ink: primary };

            return {
                height: bubbles.reduce((sum, bubble) => sum + bubble.h, 0) + 16 * unit * (bubbles.length - 1),
                draw: (y) => bubbles.forEach((bubble, index) => {
                    const mine = index % 2 === 0;
                    const x = place(bubble.w, mine ? 'start' : 'end');
                    const r = 28 * unit;
                    const tail = 6 * unit;
                    const onLeft = (mine !== rtl);
                    context.beginPath();
                    context.roundRect(x, y, bubble.w, bubble.h, onLeft ? [r, r, r, tail] : [r, r, tail, r]);
                    context.fillStyle = mine ? em.bg : soft.fill;
                    context.fill();
                    context.font = `400 ${size}px ${font}`;
                    context.fillStyle = mine ? em.ink : soft.ink;
                    bubble.rows.forEach((row, at) => say(row, rtl ? x + bubble.w - padX : x + padX, y + padY + at * size * 1.35, 'start'));
                    y += bubble.h + 16 * unit;
                }),
            };
        }
        if (style === 'facts') {
            const rowPad = 20 * unit;
            const labelWidth = bw * 0.38;
            const labelSize = lineSize * 0.85;
            const facts = details.map((item) => {
                const colon = item.search(/[:：]/);
                const label = colon > 0 ? item.slice(0, colon).trim() : '';
                const value = colon > 0 ? item.slice(colon + 1).trim() : item;
                const paren = value.indexOf(' (');
                const main = paren > 0 ? value.slice(0, paren) : value;
                let size = lineSize * 1.7;
                context.font = `700 ${size}px ${font}`;
                while (context.measureText(main).width > bw - labelWidth - 24 * unit && size > lineSize) {
                    size -= 2 * unit;
                    context.font = `700 ${size}px ${font}`;
                }
                context.font = `400 ${labelSize}px ${font}`;
                const labels = [...wrap(context, label, labelWidth).slice(0, 2), ...(paren > 0 ? wrap(context, value.slice(paren + 1).trim(), labelWidth).slice(0, 2) : [])];
                const h = Math.max(size * 1.15, labels.length * labelSize * 1.35) + rowPad * 2;

                return { main, size, labels, h };
            });

            return {
                height: facts.reduce((sum, fact) => sum + fact.h, 0),
                draw: (y) => facts.forEach((fact, index) => {
                    const rowTop = y;
                    if (index > 0) {
                        context.strokeStyle = rgba(ink.line, 0.2);
                        context.lineWidth = 1.5 * unit;
                        context.beginPath();
                        context.moveTo(bx, y);
                        context.lineTo(bx + bw, y);
                        context.stroke();
                    }
                    context.font = `700 ${fact.size}px ${font}`;
                    context.fillStyle = strong;
                    say(fact.main, place(context.measureText(fact.main).width, 'end'), rowTop + (fact.h - fact.size * 1.15) / 2);
                    fact.labels.forEach((label, at) => {
                        context.font = `${at === 0 ? 600 : 400} ${labelSize}px ${font}`;
                        context.fillStyle = at === 0 ? ink.headline : ink.muted;
                        say(label, startX(), rowTop + (fact.h - fact.labels.length * labelSize * 1.35) / 2 + at * labelSize * 1.35, 'start');
                    });
                    y += fact.h;
                }),
            };
        }
        if (style === 'dates') {
            const box = 104 * unit * Math.max(scale, 0.7);
            const size = lineSize * 0.9;
            const gap = 16 * unit;
            context.font = `600 ${size}px ${font}`;
            const rows = details.map((item) => {
                const dash = item.lastIndexOf(' — ');
                const date = dash > 0 ? item.slice(dash + 3).trim().split(/\s+/) : [];
                const lines = wrap(context, dash > 0 ? item.slice(0, dash) : item, bw - box - 26 * unit).slice(0, 2);

                return { day: date[0] ?? '', month: date[1] ?? '', lines, h: Math.max(box, lines.length * size * 1.35) };
            });

            return {
                height: rows.reduce((sum, row) => sum + row.h, 0) + gap * (rows.length - 1),
                draw: (y) => rows.forEach((row, index) => {
                    const x = place(box, 'start');
                    const top = y + (row.h - box) / 2;
                    context.fillStyle = em.bg;
                    context.beginPath();
                    context.roundRect(x, top, box, box, 18 * unit);
                    context.fill();
                    context.fillStyle = em.ink;
                    context.font = `700 ${box * 0.4}px ${FONTS.en}`;
                    say(row.day || String(index + 1), x + box / 2, top + (row.month ? box * 0.14 : box * 0.28), 'center');
                    if (row.month) {
                        context.font = `500 ${box * 0.17}px ${font}`;
                        say(row.month, x + box / 2, top + box * 0.62, 'center');
                    }
                    context.font = `600 ${size}px ${font}`;
                    context.fillStyle = ink.headline;
                    const textTop = y + (row.h - row.lines.length * size * 1.35) / 2;
                    row.lines.forEach((line, at) => say(line, startX(box + 26 * unit), textTop + at * size * 1.35, 'start'));
                    y += row.h + gap;
                }),
            };
        }
        if (style === 'circles') {
            const items = details.slice(0, 4);
            const gap = 22 * unit;
            const columns = items.length === 1 ? 1 : 2;
            const rowsCount = Math.ceil(items.length / columns);
            const d = Math.min((bw - gap) / 2, 330 * unit * scale);
            const size = lineSize * 0.82;
            const second = kind === 'dark' ? cream : rgba(primary, 0.1);

            return {
                height: rowsCount * d + (rowsCount - 1) * gap,
                draw: (y) => {
                    const total = columns * d + (columns - 1) * gap;
                    const left = bx + (bw - total) / 2;
                    items.forEach((item, index) => {
                        const column = index % columns;
                        const row = Math.floor(index / columns);
                        const visual = rtl ? columns - 1 - column : column;
                        const cx = left + visual * (d + gap) + d / 2;
                        const cy = y + row * (d + gap) + d / 2;
                        const lime = (column + row) % 2 === 0;
                        context.beginPath();
                        context.arc(cx, cy, d / 2, 0, Math.PI * 2);
                        context.fillStyle = lime ? em.bg : second;
                        context.fill();
                        context.font = `600 ${size}px ${font}`;
                        context.fillStyle = lime ? em.ink : primary;
                        const rows = wrap(context, item, d * 0.72).slice(0, 4);
                        rows.forEach((text, at) => say(text, cx, cy - (rows.length * size * 1.3) / 2 + at * size * 1.3, 'center'));
                    });
                },
            };
        }
        context.font = `400 ${lineSize}px ${font}`;
        const rows = details.flatMap((line) => wrap(context, line, bw).slice(0, 2));
        const lh = lineSize * 1.45;

        return {
            height: rows.length * lh,
            draw: (y) => {
                context.font = `400 ${lineSize}px ${font}`;
                context.fillStyle = ink.details;
                const [x, align] = lineX();
                rows.forEach((row, index) => say(row, x, y + index * lh, align));
            },
        };
    };

    /** The big number: its first word largest (in Latin digits), the rest beside it, or in a box. */
    const numberBlock = (scale: number): Block => {
        if (s.number_style === 'none' || !state.number) return { height: 0, draw: () => undefined };
        const tokens = state.number.split(/\s+/);
        const main = /\d/.test(tokens[0]) ? tokens[0] : state.number;
        const rest = main === state.number ? '' : tokens.slice(1).join(' ');
        if (s.number_style === 'box') {
            const size = 110 * unit * scale;
            const restSize = 30 * unit * scale;
            context.font = `700 ${size}px ${FONTS.en}`;
            const mainWidth = context.measureText(main).width;
            context.font = `500 ${restSize}px ${font}`;
            const w = Math.max(mainWidth, context.measureText(rest).width) + 80 * unit;
            const h = size * 1.05 + (rest ? restSize * 1.5 : 0) + 44 * unit;

            return {
                height: h,
                draw: (y) => {
                    const x = place(Math.max(w, h * 0.9), flow);
                    const width = Math.max(w, h * 0.9);
                    context.fillStyle = em.bg;
                    context.beginPath();
                    context.roundRect(x, y, width, h, 28 * unit);
                    context.fill();
                    context.fillStyle = em.ink;
                    context.save();
                    context.direction = 'ltr';
                    context.font = `700 ${size}px ${FONTS.en}`;
                    say(main, x + width / 2, y + 22 * unit, 'center');
                    context.restore();
                    if (rest) {
                        context.font = `500 ${restSize}px ${font}`;
                        say(rest, x + width / 2, y + 22 * unit + size * 1.05, 'center');
                    }
                },
            };
        }
        let size = 210 * unit * scale * (W > H ? 0.8 : 1);
        const restSize = 46 * unit * scale;
        const widths = (): [number, number] => {
            context.font = `700 ${size}px ${FONTS.en}`;
            const mainWidth = context.measureText(main).width;
            context.font = `600 ${restSize}px ${font}`;

            return [mainWidth, rest ? context.measureText(rest).width + 24 * unit : 0];
        };
        let [mainWidth, restWidth] = widths();
        while (mainWidth + restWidth > bw && size > 60 * unit) {
            size -= 8 * unit;
            [mainWidth, restWidth] = widths();
        }

        return {
            height: size * 1.02,
            draw: (y) => {
                const x = place(mainWidth + restWidth, flow);
                context.save();
                context.direction = 'ltr';
                context.font = `700 ${size}px ${FONTS.en}`;
                context.fillStyle = strong;
                say(main, rtl ? x + restWidth : x, y);
                context.restore();
                if (rest) {
                    context.font = `600 ${restSize}px ${font}`;
                    context.fillStyle = ink.headline;
                    say(rest, rtl ? x : x + mainWidth + 24 * unit, y + size * 0.74 - restSize);
                }
            },
        };
    };

    // Sized to fit the room: the headline (at most 4 lines, 5 when very large) and everything under it shrink together.
    const marks = words(s.emphasis === 'none' ? state.headline.replace(/\*/g, '') : state.headline);
    const boxed = s.emphasis === 'pill' || s.emphasis === 'box';
    // Highlights need room so they don't touch the line under them (lime words on forest need none).
    const decorated = s.emphasis !== 'none' && !(s.emphasis === 'color' && kind === 'dark') && marks.some((mark) => mark.marked);
    const lineHeight = decorated ? (s.headline_size === 'xxl' ? 1.34 : 1.5) : (s.headline_size === 'xxl' ? 1.06 : 1.25);
    const badgeAbove = hasBadge && (s.badge_position === 'above_headline' || (s.badge_position === 'above_card' && s.layout !== 'card'));
    const measure = (scale: number) => {
        let size = HEADLINE[s.headline_size] * unit * (W > H ? 0.82 : 1) * scale;
        let headline: Run[][] = [];
        do {
            context.font = `700 ${size}px ${font}`;
            headline = wrapRuns(context, marks, bw, boxed ? size * 0.6 : 0);
            size -= 4 * unit;
        } while (headline.length > (s.headline_size === 'xxl' ? 5 : 4) && size > 30 * unit);
        size += 4 * unit;
        const number = numberBlock(scale);
        const block = detailsBlock(scale);
        const arrow = s.arrow === 'line' ? 52 * unit * Math.max(scale, 0.8) : 0;
        const button = s.button ? 76 * unit * Math.max(scale, 0.8) : 0;
        const height = (badgeAbove ? badgeHeight + 26 * unit : 0) + (number.height ? number.height + 20 * unit : 0) + headline.length * size * lineHeight
            + (block.height ? 26 * unit + block.height : 0) + (arrow ? 30 * unit + arrow : 0) + (button ? 32 * unit + button : 0);

        return { size, headline, number, block, arrow, button, height };
    };
    let fit = measure(1);
    for (let scale = 0.92; fit.height > room.bottom - room.top && scale > 0.5; scale -= 0.08) {
        fit = measure(scale);
    }
    const { size, headline, number, block, arrow, button, height: blockHeight } = fit;
    const middle = s.layout === 'center' || split || (framed && s.frame_position !== 'top');
    let y = s.layout === 'top' || (framed && s.frame_position === 'top') ? room.top
        : middle ? room.top + Math.max(0, (room.bottom - room.top - blockHeight) / 2)
            : room.bottom - blockHeight;
    if (s.layout === 'card') {
        context.fillStyle = cardColor;
        context.beginPath();
        context.roundRect(inner.x, y - cardPad, inner.w, blockHeight + cardPad * 2, 28 * unit);
        context.fill();
        if (badgeOverCard) {
            drawBadge(along(badgeWidth(), s.align), y - cardPad - badgeHeight - 20 * unit, badgeWidth());
        }
    }
    if (badgeAbove) {
        drawBadge(place(badgeWidth(), flow), y, badgeWidth());
        y += badgeHeight + 26 * unit;
    }
    if (number.height) {
        number.draw(y);
        y += number.height + 20 * unit;
    }

    // The headline, run by run so highlighted words get their pill, box, colour, underline or circle.
    context.font = `700 ${size}px ${font}`;
    const space = context.measureText(' ').width;
    for (const line of headline) {
        const width = line.reduce((sum, run) => sum + run.width, 0) + space * (line.length - 1);
        let x = place(width, flow);
        const whole = context.measureText(line.map((run) => run.text).join(' '));
        const [lineTop, lineBottom] = [y - whole.actualBoundingBoxAscent, y + whole.actualBoundingBoxDescent];
        for (const run of rtl ? [...line].reverse() : line) {
            const inset = run.marked && boxed ? size * 0.3 : 0;
            let color = headlineColor;
            if (run.marked) {
                const own = context.measureText(run.text);
                const [top, bottom] = [y - own.actualBoundingBoxAscent, y + own.actualBoundingBoxDescent];
                context.fillStyle = em.bg;
                context.strokeStyle = kind === 'accent' ? primary : accent;
                context.lineWidth = size * 0.06;
                context.lineCap = 'round';
                if (boxed) {
                    context.beginPath();
                    const padY = size * 0.16;
                    context.roundRect(x, lineTop - padY, run.width, lineBottom - lineTop + padY * 2, s.emphasis === 'pill' ? (lineBottom - lineTop + padY * 2) / 2 : size * 0.12);
                    context.fill();
                    color = em.ink;
                } else if (s.emphasis === 'color') {
                    if (kind === 'dark') {
                        color = accent;
                    } else {
                        context.fillStyle = em.marker;
                        context.fillRect(x, top + (bottom - top) * 0.5, run.width, (bottom - top) * 0.55);
                    }
                } else if (s.emphasis === 'underline') {
                    context.beginPath();
                    const under = bottom + size * 0.1;
                    context.moveTo(x, under);
                    context.quadraticCurveTo(x + run.width / 2, under + size * 0.12, x + run.width, under - size * 0.04);
                    context.stroke();
                } else if (s.emphasis === 'circle') {
                    context.lineWidth = size * 0.05;
                    context.beginPath();
                    context.ellipse(x + run.width / 2, (top + bottom) / 2, run.width / 2 + size * 0.3, (bottom - top) / 2 + size * 0.2, -0.04, 0, Math.PI * 2);
                    context.stroke();
                }
            }
            context.font = `700 ${size}px ${font}`;
            context.fillStyle = color;
            say(run.text, x + inset, y);
            x += run.width + space;
        }
        y += size * lineHeight;
    }
    if (block.height) {
        y += 26 * unit;
        block.draw(y);
        y += block.height;
    }
    if (arrow) {
        y += 30 * unit;
        const w = arrow * 4.6;
        const x = place(w, flow);
        context.strokeStyle = ink.line;
        context.lineWidth = 2.5 * unit;
        context.beginPath();
        context.roundRect(x, y, w, arrow, arrow / 2);
        context.stroke();
        arrowLine(context, rtl ? x + w - 26 * unit : x + 26 * unit, rtl ? x + 26 * unit : x + w - 26 * unit, y + arrow / 2, 11 * unit);
        y += arrow;
    }
    if (button) {
        y += 32 * unit;
        const label = config.button[state.locale];
        context.font = `700 ${button * 0.4}px ${font}`;
        const w = context.measureText(label).width + button + 56 * unit;
        const x = place(w, flow);
        context.fillStyle = em.bg;
        context.beginPath();
        context.roundRect(x, y, w, button, button / 2);
        context.fill();
        const d = button - 16 * unit;
        const cx = rtl ? x + 8 * unit + d / 2 : x + w - 8 * unit - d / 2;
        context.fillStyle = em.ink;
        context.beginPath();
        context.arc(cx, y + button / 2, d / 2, 0, Math.PI * 2);
        context.fill();
        context.strokeStyle = em.bg;
        context.lineWidth = 3 * unit;
        context.lineCap = 'round';
        arrowLine(context, cx - (rtl ? -1 : 1) * d * 0.2, cx + (rtl ? -1 : 1) * d * 0.2, y + button / 2, d * 0.14);
        context.fillStyle = em.ink;
        say(label, rtl ? x + w - 30 * unit : x + 30 * unit, y + (button - button * 0.4) / 2 - button * 0.03, 'start');
    }
}

/** Studio → Templates: a small picture of each template, drawn one after another with sample words. */
async function previews(root: HTMLElement): Promise<void> {
    const config = JSON.parse(root.dataset.config ?? '{}') as Config;
    const locale: Locale = document.documentElement.lang === 'ar' ? 'ar' : 'en';
    const design = config.defaults[locale];
    const canvas = document.createElement('canvas');
    const small = document.createElement('canvas');
    for (const image of Array.from(root.querySelectorAll<HTMLImageElement>('[data-preview]'))) {
        const settings = config.templates[image.dataset.preview ?? ''];
        if (!settings) continue;
        const samples = config.samples?.[locale] ?? {};
        const lines = samples[settings.lines_style] ?? design.lines;
        await draw(canvas, config, {
            locale, size: 'square', badge: design.badge, headline: design.headline, number: design.number ?? '', lines, tagline: design.tagline,
            usePhoto: true, photo: null, zoom: 100, focusX: 50, focusY: 50, settings,
        });
        small.width = 420;
        small.height = Math.round(420 * canvas.height / canvas.width);
        small.getContext('2d')!.drawImage(canvas, 0, 0, small.width, small.height);
        image.src = small.toDataURL('image/jpeg', 0.85);
    }
}

function start(): void {
    const gallery = document.querySelector<HTMLElement>('[data-template-previews]');
    if (gallery) {
        void previews(gallery);
        return;
    }
    const root = document.querySelector<HTMLElement>('[data-studio-designer]');
    const canvas = root?.querySelector<HTMLCanvasElement>('[data-canvas]');
    if (!root || !canvas) return;
    const config = JSON.parse(root.dataset.config ?? '{}') as Config;
    const field = <T extends HTMLElement>(name: string) => root.querySelector<T>(`[data-field="${name}"]`)!;
    const template = field<HTMLSelectElement>('template');
    const locale = field<HTMLSelectElement>('locale');
    const size = field<HTMLSelectElement>('size');
    const badge = field<HTMLInputElement>('badge');
    const headline = field<HTMLTextAreaElement>('headline');
    const number = field<HTMLInputElement>('number');
    const lines = field<HTMLTextAreaElement>('lines');
    const tagline = field<HTMLInputElement>('tagline');
    const slide = field<HTMLSelectElement>('slide');
    const photo = field<HTMLInputElement>('photo');
    const ownPhoto = field<HTMLInputElement>('own_photo');
    const originalPhoto = root.querySelector<HTMLButtonElement>('[data-action="original-photo"]');
    const zoom = field<HTMLInputElement>('photo_zoom');
    const focusX = field<HTMLInputElement>('photo_x');
    const focusY = field<HTMLInputElement>('photo_y');
    const controls = Array.from(root.querySelectorAll<HTMLInputElement | HTMLSelectElement>('[data-setting]'));
    const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
    let own: string | null = null;
    // A saved picture's own photo being chosen again: its saved settings stay as they were.
    let restoringPhoto = false;

    const settings = (): Settings => Object.fromEntries(controls.map((control) => [
        control.dataset.setting!,
        control instanceof HTMLInputElement && control.type === 'checkbox' ? control.checked : control instanceof HTMLInputElement && control.type === 'range' ? Number(control.value) : control.value,
    ])) as unknown as Settings;
    // The chosen template's settings into the controls.
    const applyTemplate = (): void => {
        const chosen = config.templates[template.value];
        for (const control of controls) {
            const value = (chosen as unknown as Record<string, unknown>)[control.dataset.setting!];
            if (control instanceof HTMLInputElement && control.type === 'checkbox') control.checked = Boolean(value);
            else control.value = String(value);
        }
    };
    const state = (): State => ({
        locale: locale.value as Locale,
        size: size.value,
        badge: badge.value.trim(),
        headline: headline.value.trim(),
        number: number.value.trim(),
        lines: lines.value.split('\n').map((line) => line.trim()).filter(Boolean),
        tagline: tagline.value.trim(),
        usePhoto: photo.checked,
        photo: own,
        zoom: Number(zoom.value),
        focusX: Number(focusX.value),
        focusY: Number(focusY.value),
        settings: settings(),
    });
    // The words of the chosen language, as the site suggests them.
    const fill = (): void => {
        const design = config.defaults[locale.value as Locale];
        const chosen = design.slides[Number(slide.value)] ?? design.slides[0] ?? design;
        // Only a carousel (more than one slide) shows the slide picker.
        root.querySelector('[data-slides-field]')?.classList.toggle('hidden', design.slides.length < 2);
        badge.value = chosen.badge;
        headline.value = chosen.headline;
        number.value = Number(slide.value) === 0 ? design.number ?? '' : '';
        lines.value = chosen.lines.join('\n');
        tagline.value = design.tagline;
        photo.disabled = !design.photo && !own;
        for (const input of [badge, headline, number, lines, tagline]) input.dir = locale.value === 'ar' ? 'rtl' : 'ltr';
    };
    let queued = false;
    const redraw = (): void => {
        if (queued) return;
        queued = true;
        requestAnimationFrame(() => {
            queued = false;
            void draw(canvas, config, state());
        });
    };

    // The staff's own photo for this picture: kept in the browser only, drawn like the idea's photo.
    const useOriginal = (): void => {
        if (own) URL.revokeObjectURL(own);
        own = null;
        originalPhoto?.classList.add('hidden');
        photo.disabled = !config.defaults[locale.value as Locale].photo;
        redraw();
    };
    ownPhoto.addEventListener('change', () => {
        const file = ownPhoto.files?.[0];
        if (!file) {
            useOriginal();

            return;
        }
        if (own) URL.revokeObjectURL(own);
        own = URL.createObjectURL(file);
        root.querySelector('[data-photo-again]')?.classList.add('hidden');
        photo.disabled = false;
        photo.checked = true;
        const current = settings();
        const background = controls.find((control) => control.dataset.setting === 'background');
        if (!restoringPhoto && background && current.background !== 'photo' && current.layout !== 'split' && current.layout !== 'framed') {
            background.value = 'photo';
        }
        restoringPhoto = false;
        originalPhoto?.classList.remove('hidden');
        redraw();
    });
    originalPhoto?.addEventListener('click', () => {
        ownPhoto.value = '';
        ownPhoto.dispatchEvent(new Event('change', { bubbles: true }));
    });
    template.addEventListener('change', () => { applyTemplate(); redraw(); });
    locale.addEventListener('change', () => { fill(); redraw(); });
    slide.addEventListener('change', () => { fill(); redraw(); });
    for (const input of [size, badge, headline, number, lines, tagline, photo, zoom, focusX, focusY, ...controls]) {
        input.addEventListener('input', redraw);
        input.addEventListener('change', redraw);
    }

    // Saving: a bar for the upload and a line saying how it went, beside the buttons.
    const status = root.querySelector<HTMLElement>('[data-save-status]');
    const say = (message: SaveMessage, tone: 'busy' | 'done' | 'error', percent: number | null = null): void => {
        if (!status) return;
        status.classList.remove('hidden');
        const progress = status.querySelector<HTMLElement>('[data-save-progress]')!;
        progress.classList.toggle('hidden', percent === null);
        if (percent !== null) {
            status.querySelector<HTMLElement>('[data-save-bar]')!.style.width = `${percent}%`;
            progress.setAttribute('aria-valuenow', String(Math.round(percent)));
        }
        const line = status.querySelector<HTMLElement>('[data-save-message]')!;
        line.textContent = config.messages?.[message] ?? '';
        line.className = `text-xs ${tone === 'error' ? 'text-red-700' : tone === 'done' ? 'text-green-700' : 'text-gray-600'}`;
    };
    const busy = (button: HTMLButtonElement, on: boolean): void => {
        button.disabled = on;
        button.querySelector('[data-idle]')?.classList.toggle('hidden', on);
        button.querySelector('[data-busy]')?.classList.toggle('hidden', !on);
    };
    const encode = (type: string, quality?: number): Promise<Blob | null> => new Promise((resolve, reject) => {
        try {
            canvas.toBlob(resolve, type, quality);
        } catch (error) {
            reject(error);
        }
    });
    // The picture as drawn now. A canvas holding a picture from another site cannot be exported (unexportable).
    const picture = async (): Promise<Blob> => {
        await draw(canvas, config, state());
        const png = await encode('image/png').catch(() => null);
        if (!png) throw new Error('unexportable');

        return png;
    };
    // What is uploaded: the PNG, or a JPEG when the PNG is larger than the server takes.
    const upload = async (): Promise<Blob> => {
        const png = await picture();
        const limit = config.maxUpload ?? Infinity;
        if (png.size <= limit) return png;
        for (const quality of [0.92, 0.85, 0.75]) {
            const jpeg = await encode('image/jpeg', quality).catch(() => null);
            if (jpeg && jpeg.size <= limit) return jpeg;
        }
        throw new Error('too_large');
    };
    // Sent with its upload progress (fetch has none); resolves with the HTTP status, 0 when offline.
    const send = (url: string, form: FormData, progress: (share: number) => void): Promise<number> => new Promise((resolve) => {
        const request = new XMLHttpRequest();
        request.open('POST', url);
        request.setRequestHeader('X-CSRF-TOKEN', token);
        request.setRequestHeader('Accept', 'application/json');
        request.timeout = 120000;
        request.upload.addEventListener('progress', (event) => event.lengthComputable && progress(event.loaded / event.total));
        request.addEventListener('load', () => resolve(request.status));
        request.addEventListener('error', () => resolve(0));
        request.addEventListener('timeout', () => resolve(0));
        request.send(form);
    });
    const failure = (code: number): SaveMessage => ({ 0: 'offline', 413: 'too_large', 419: 'session_expired' } as Record<number, SaveMessage>)[code] ?? 'save_failed';

    root.querySelector('[data-action="download"]')?.addEventListener('click', async () => {
        const blob = await picture().catch(() => null);
        if (!blob) {
            say('unexportable', 'error');

            return;
        }
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `saas-${config.id}-${locale.value}-${size.value}-${Number(slide.value) + 1}.png`;
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 1000);
    });
    root.querySelector<HTMLButtonElement>('[data-action="save"]')?.addEventListener('click', async (event) => {
        const button = event.currentTarget as HTMLButtonElement;
        if (!config.saveUrl || button.disabled) return;
        busy(button, true);
        say('saving', 'busy', 5);
        let blob: Blob;
        try {
            blob = await upload();
        } catch (error) {
            say((error as Error).message === 'too_large' ? 'too_large' : 'unexportable', 'error');
            busy(button, false);

            return;
        }
        const form = new FormData();
        form.append('image', blob, blob.type === 'image/png' ? 'design.png' : 'design.jpg');
        form.append('locale', locale.value);
        form.append('size', size.value);
        form.append('slide', String(Number(slide.value) + 1));
        form.append('design', JSON.stringify({
            template: template.value,
            badge: badge.value,
            headline: headline.value,
            number: number.value,
            lines: lines.value,
            tagline: tagline.value,
            use_photo: photo.checked,
            own_photo: own !== null,
            zoom: Number(zoom.value),
            x: Number(focusX.value),
            y: Number(focusY.value),
            settings: settings(),
        }));
        const code = await send(config.saveUrl, form, (share) => say('saving', 'busy', 5 + share * 90));
        if (code >= 200 && code < 300) {
            // Saved: the page comes back with the picture among the saved ones.
            say('saved', 'done', 100);
            window.location.reload();

            return;
        }
        say(failure(code), 'error');
        busy(button, false);
    });
    root.querySelector<HTMLButtonElement>('[data-action="save-default"]')?.addEventListener('click', async (event) => {
        const button = event.currentTarget as HTMLButtonElement;
        if (button.disabled) return;
        busy(button, true);
        say('saving_default', 'busy');
        const response = await fetch(config.templateUrl.replace('__template__', template.value), {
            method: 'PUT',
            body: JSON.stringify({ settings: settings() }),
            headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json', 'Content-Type': 'application/json' },
        }).catch(() => null);
        busy(button, false);
        if (response?.ok) {
            config.templates[template.value] = (await response.json()).settings as Settings;
            say('saved_default', 'done');
        } else {
            say(response ? (response.status === 419 ? 'session_expired' : 'default_failed') : 'offline', 'error');
        }
    });

    // A saved picture back in the designer, as it was saved; its own photo (never uploaded) is chosen again.
    const photoAgain = root.querySelector('[data-photo-again]');
    for (const button of document.querySelectorAll<HTMLButtonElement>('[data-edit-design]')) {
        button.addEventListener('click', () => {
            const saved = JSON.parse(button.dataset.editDesign ?? '{}') as SavedDesign;
            useOriginal();
            ownPhoto.value = '';
            locale.value = saved.locale;
            size.value = saved.size;
            slide.value = String(saved.slide - 1);
            fill();
            if (config.templates[saved.template]) template.value = saved.template;
            applyTemplate();
            for (const control of controls) {
                const value = (saved.settings as Record<string, unknown>)[control.dataset.setting!];
                if (value === undefined) continue;
                if (control instanceof HTMLInputElement && control.type === 'checkbox') control.checked = Boolean(value);
                else control.value = String(value);
            }
            badge.value = saved.badge;
            headline.value = saved.headline;
            number.value = saved.number;
            lines.value = saved.lines;
            tagline.value = saved.tagline;
            photo.checked = saved.use_photo;
            zoom.value = String(saved.zoom);
            focusX.value = String(saved.x);
            focusY.value = String(saved.y);
            photoAgain?.classList.toggle('hidden', !saved.own_photo);
            restoringPhoto = saved.own_photo;
            document.querySelector('[data-editing]')?.classList.remove('hidden');
            redraw();
            root.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }

    applyTemplate();
    fill();
    redraw();
}

start();
