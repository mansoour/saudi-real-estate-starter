/** The preview stays inside its panel; nothing is published until the form is saved. */
export function stylingEditor(values, localFonts, googleWeights = {}) {
    return {
        values,
        mode: 'light',
        fontLink: null,
        init() {
            this.$watch('values.fonts', () => this.loadFonts());
            this.loadFonts();
        },
        destroy() { this.fontLink?.remove(); },
        loadFonts() {
            const families = [...new Set(Object.values(this.values.fonts).filter(font => font !== 'local'))];
            if (!families.length) {
                this.fontLink?.remove();
                this.fontLink = null;
                return;
            }
            if (!this.fontLink) {
                this.fontLink = document.createElement('link');
                this.fontLink.rel = 'stylesheet';
                document.head.append(this.fontLink);
            }
            this.fontLink.href = 'https://fonts.googleapis.com/css2?' + families.map(font => 'family=' + encodeURIComponent(font) + ':wght@' + (googleWeights[font] ?? '400;500;600;700')).join('&') + '&display=swap';
        },
        family(role) {
            const choice = this.values.fonts[role];
            return '"' + (choice === 'local' ? 'Site ' + localFonts[role] : choice) + '", sans-serif';
        },
        contrast(hex) {
            const values = hex.match(/[0-9a-f]{2}/gi)?.map(part => {
                const value = parseInt(part, 16) / 255;
                return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
            });
            if (!values || values.length !== 3) { return '#ffffff'; }
            return values[0] * 0.2126 + values[1] * 0.7152 + values[2] * 0.0722 > 0.179 ? '#000000' : '#ffffff';
        },
        get colors() { return this.values[this.mode]; },
    };
}
