/**
 * A field visitors can type in or pick from: the list under it narrows as they type, in Arabic or
 * English (spelling variants of alef, taa marbuta and yaa match each other). Picking an item fills
 * one or more hidden fields (a district sets its city too). Keyboard: up, down, enter, escape.
 */
export interface ComboItem {
    label: string;
    hint?: string;
    group?: string;
    /** The form fields this item fills: name => value. An item with no values clears them. */
    fields: Record<string, string>;
    /** Words to match, in every language. */
    search: string;
}

/** Lower case, Arabic letters unified and diacritics removed, for matching typed text. */
export function normalizeSearch(text: string): string {
    return text
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[\u064B-\u065F\u0670\u0640]/g, '')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[أإآا]/g, 'ا')
        .replace(/ة/g, 'ه')
        .replace(/[ىي]/g, 'ي')
        .replace(/\s+/g, ' ')
        .trim();
}

/** The items whose words contain every typed word (all of them when nothing is typed). */
export function matchItems(items: ComboItem[], query: string, limit = 60): ComboItem[] {
    const words = normalizeSearch(query).split(' ').filter(Boolean);
    const found = words.length === 0 ? items : items.filter((item) => words.every((word) => item.search.includes(word)));

    return found.slice(0, limit);
}

export function comboField(options: { items: ComboItem[]; fields: string[]; values?: Record<string, string> }) {
    const items = options.items.map((item) => ({ ...item, search: normalizeSearch(`${item.label} ${item.search}`) }));

    return {
        open: false,
        query: '',
        active: 0,
        typed: false,
        items,
        values: Object.fromEntries(options.fields.map((field) => [field, options.values?.[field] ?? ''])) as Record<string, string>,

        init(this: { query: string; values: Record<string, string> }) {
            const chosen = items.find((item) => Object.values(item.fields).some(Boolean) && options.fields.every((field) => (item.fields[field] ?? '') === this.values[field]));
            this.query = chosen ? chosen.label : '';
        },

        get matches(): ComboItem[] {
            return this.typed ? matchItems(this.items, this.query) : this.items.slice(0, 60);
        },

        show() {
            this.open = true;
            this.typed = false;
            this.active = 0;
        },

        type() {
            this.open = true;
            this.typed = true;
            this.active = 0;
            for (const field of options.fields) {
                this.values[field] = '';
            }
        },

        choose(item: ComboItem | undefined) {
            if (!item) {
                return;
            }
            for (const field of options.fields) {
                this.values[field] = item.fields[field] ?? '';
            }
            this.query = Object.values(item.fields).some(Boolean) ? item.label : '';
            this.open = false;
            this.typed = false;
        },

        move(this: { open: boolean; active: number; matches: ComboItem[]; $nextTick: (fn: () => void) => void; $refs: Record<string, HTMLElement> }, step: number) {
            if (!this.open) {
                this.open = true;
                return;
            }
            this.active = Math.min(Math.max(this.active + step, 0), Math.max(this.matches.length - 1, 0));
            this.$nextTick(() => this.$refs.list?.querySelector(`[data-index="${this.active}"]`)?.scrollIntoView({ block: 'nearest' }));
        },

        enter(this: { open: boolean; matches: ComboItem[]; active: number; choose: (item: ComboItem | undefined) => void }, event: Event) {
            if (this.open) {
                event.preventDefault();
                this.choose(this.matches[this.active]);
            }
        },
    };
}
