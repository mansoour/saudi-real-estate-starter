import { describe, expect, it } from 'vitest';
import { matchItems, normalizeSearch } from '../../js/combo-field';

describe('combo field matching', () => {
    it('unifies Arabic spellings and case', () => {
        expect(normalizeSearch('  الْمَلْقَا ')).toBe('الملقا');
        expect(normalizeSearch('أبحر')).toBe(normalizeSearch('ابحر'));
        expect(normalizeSearch('جدة')).toBe(normalizeSearch('جده'));
        expect(normalizeSearch('Al MALQA')).toBe('al malqa');
    });

    it('keeps items containing every typed word, in either language', () => {
        const items = [
            { label: 'Al Malqa', fields: { city: 'riyadh', district: 'al_malqa' }, search: normalizeSearch('al malqa الملقا riyadh الرياض') },
            { label: 'Al Shati', fields: { city: 'jeddah', district: 'al_shati' }, search: normalizeSearch('al shati الشاطئ jeddah جدة') },
        ];
        expect(matchItems(items, 'malqa').map((i) => i.label)).toEqual(['Al Malqa']);
        expect(matchItems(items, 'جده').map((i) => i.label)).toEqual(['Al Shati']);
        expect(matchItems(items, 'al riyadh').map((i) => i.label)).toEqual(['Al Malqa']);
        expect(matchItems(items, '')).toHaveLength(2);
    });
});
