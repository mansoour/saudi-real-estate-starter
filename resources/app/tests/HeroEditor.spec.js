import { describe, it, expect } from 'vitest';
import { heroEditor } from '../../js/hero-editor';

describe('Homepage hero admin preview', () => {
    const library = [
        { value: 'builtin:background', label: 'background', url: '/bg.webp' },
        { value: 'builtin:scene-1-laptop', label: 'laptop', url: '/laptop.webp' },
    ];
    const settings = () => ({
        enabled: '1',
        colors: { primary_bg: '#183D32', primary_text: '#F5F5EC', secondary_bg: '#F5F5EC', secondary_text: '#183D32', secondary_border: '#183D32' },
        scenes: [{ elements: [
            { asset: 'builtin:scene-1-laptop', x: 52, y: 60, w: 62, z: 3, mobile: '0', float: '1' },
            { asset: '', x: 50, y: 50, w: 20, z: 1, mobile: '1', float: '0' },
            { asset: 'upload:gone.png', x: 10, y: 10, w: 10, z: 2, mobile: '1', float: '0' },
        ] }],
    });

    it('turns old "0"/"1" input into booleans for the checkboxes', () => {
        const editor = heroEditor(settings(), library);
        expect(editor.hero.enabled).toBe(true);
        expect(editor.hero.scenes[0].elements[0].mobile).toBe(false);
        expect(editor.hero.scenes[0].elements[0].float).toBe(true);
    });

    it('places only pictures that exist, at their centre, in layer order', () => {
        const editor = heroEditor(settings(), library);
        expect(editor.previewElements('center')).toHaveLength(1);
        expect(editor.elementStyle(editor.previewElements('center')[0])).toEqual({ left: '52%', top: '60%', width: '62%', zIndex: 3, translate: '-50% -50%' });
        expect(editor.buttonStyle({ style: 'secondary' })).toEqual({ backgroundColor: '#F5F5EC', color: '#183D32', borderColor: '#183D32' });
    });
});
