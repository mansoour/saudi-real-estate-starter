import { describe, it, expect, afterEach } from 'vitest';
import { stylingEditor } from '../../js/styling-editor';

const localFonts = { body: 'Inter', heading: 'Inter Tight', arabic: 'IBM Plex Sans Arabic' };
const values = () => ({ fonts: { body: 'local', heading: 'local', arabic: 'local' }, light: { primary: '#183D32' }, dark: { primary: '#14271F' } });

afterEach(() => { document.head.querySelectorAll('link').forEach(link => link.remove()); });

describe('Styling preview', () => {
    it('keeps default font previews local and chooses the selected language family', () => {
        const editor = stylingEditor(values(), localFonts);
        editor.loadFonts();
        expect(document.head.querySelector('link')).toBeNull();
        expect(editor.family('heading')).toBe('"Site Inter Tight", sans-serif');
        expect(editor.family('arabic')).toBe('"Site IBM Plex Sans Arabic", sans-serif');
    });

    it('loads only selected Google families and removes the request when defaults are restored', () => {
        const editor = stylingEditor(values(), localFonts);
        editor.values.fonts.body = 'Roboto';
        editor.values.fonts.heading = 'Roboto';
        editor.loadFonts();
        expect(document.head.querySelectorAll('link')).toHaveLength(1);
        expect(new URL(editor.fontLink.href).searchParams.getAll('family')).toEqual(['Roboto:wght@400;500;600;700']);
        editor.values.fonts = { body: 'local', heading: 'local', arabic: 'local' };
        editor.loadFonts();
        expect(document.head.querySelector('link')).toBeNull();
    });

    it('switches the preview theme without changing website styles and selects readable labels', () => {
        const editor = stylingEditor(values(), localFonts);
        const original = document.documentElement.style.cssText;
        editor.mode = 'dark';
        expect(editor.colors.primary).toBe('#14271F');
        expect(document.documentElement.style.cssText).toBe(original);
        expect(editor.contrast('#183D32')).toBe('#ffffff');
        expect(editor.contrast('#BDFB60')).toBe('#000000');
    });
    it('requests only available weights for static Google font families', () => {
        const editor = stylingEditor(values(), localFonts, { Lato: '400;700', Tajawal: '400;500;700' });
        editor.values.fonts.body = 'Lato';
        editor.values.fonts.arabic = 'Tajawal';
        editor.loadFonts();
        expect(new URL(editor.fontLink.href).searchParams.getAll('family')).toEqual(['Lato:wght@400;700', 'Tajawal:wght@400;500;700']);
    });

});
