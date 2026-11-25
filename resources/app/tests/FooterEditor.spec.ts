import { describe, expect, it } from 'vitest';
import { footerEditor } from '../../js/footer-editor';

describe('Footer editor', () => {
    it('keeps disabled image checkboxes off after validation returns string values', () => {
        const editor = footerEditor({ assets: [{ id: 'fixture', enabled: '0' }], socials: [] });
        expect(editor.assets[0]!.enabled).toBe(false);
    });

    it('preserves remaining uploaded image row identities when another row is removed', () => {
        const editor = footerEditor({ assets: [{ id: 'first', file: 'first.png', enabled: true }, { id: 'second', file: 'second.png', enabled: true }], socials: [] });
        const remaining = editor.assets[1]!;
        editor.removeAsset(editor.assets[0]!._key);
        editor.addAsset('payment');
        expect(editor.assets[0]).toBe(remaining);
        expect(editor.assets[0]!.file).toBe('second.png');
        expect(new Set(editor.assets.map(row => row._key)).size).toBe(2);
    });

    it('lets admins add many social links and remove a selected link without clearing the rest', () => {
        const editor = footerEditor({ socials: [], assets: [] });
        for (let index = 0; index < 20; index++) editor.addSocial();
        const last = editor.socials[19];
        editor.removeSocial(editor.socials[3]!._key);
        expect(editor.socials).toHaveLength(19);
        expect(editor.socials[18]).toBe(last);
    });
});
