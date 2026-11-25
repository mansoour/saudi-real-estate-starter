/**
 * Admin → Styling → Homepage hero. Keeps the form's values in one object so the preview
 * (background, colours, text, buttons and picture placement) follows every change before
 * anything is saved. Positions use the same % rules as the homepage (resources/css/app.css).
 */
const BOOLEAN_KEYS = new Set(['enabled', 'animations', 'autoplay', 'mobile', 'float', 'new_tab', 'descend', 'scroll']);

/** Old form input arrives as "0"/"1"; checkboxes need real booleans. */
function normalise(value, key = '') {
    if (Array.isArray(value)) {
        return value.map((item) => normalise(item));
    }
    if (value && typeof value === 'object') {
        return Object.fromEntries(Object.entries(value).map(([name, item]) => [name, normalise(item, name)]));
    }
    if (BOOLEAN_KEYS.has(key)) {
        return value === true || value === 1 || value === '1';
    }

    return value;
}

export function heroEditor(settings, library) {
    return {
        // Buttons saved before the video option open their link.
        hero: (() => { const hero = normalise(settings); hero.buttons = (hero.buttons ?? []).map((button) => ({ action: 'link', video_url: '', ...button })); return hero; })(),
        library: Object.fromEntries(library.map((item) => [item.value, item.url])),
        previewScene: 0,
        imageUrl(reference) {
            return this.library[reference] ?? null;
        },
        get scene() {
            return this.hero.scenes[this.previewScene];
        },
        /** Pictures placed by their centre ("center") or standing on the lower edge ("bottom"). */
        previewElements(anchor = 'center') {
            return this.scene.elements
                .filter((element) => this.imageUrl(element.asset) && (element.anchor ?? 'center') === anchor)
                .sort((a, b) => Number(a.z) - Number(b.z));
        },
        elementStyle(element) {
            const placement = (element.anchor ?? 'center') === 'bottom'
                ? { bottom: `${100 - element.y}%`, translate: '-50% 0' }
                : { top: `${element.y}%`, translate: '-50% -50%' };

            return { left: `${element.x}%`, width: `${element.w}%`, zIndex: element.z, ...placement };
        },
        buttonStyle(button) {
            const colors = this.hero.colors;
            return button.style === 'primary'
                ? { backgroundColor: colors.primary_bg, color: colors.primary_text, borderColor: colors.primary_bg }
                : { backgroundColor: colors.secondary_bg, color: colors.secondary_text, borderColor: colors.secondary_border };
        },
    };
}
