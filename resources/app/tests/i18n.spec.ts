import { describe, expect, it } from 'vitest';
import { createI18n } from 'vue-i18n';
import { createAppI18n } from '@/i18n';
import { createPluralRule } from '@/i18n/plural';
import en from '@/i18n/catalogs/en.json';
import ar from '@/i18n/catalogs/ar.json';

const locales = [
    { code: 'en', nativeName: 'English', direction: 'ltr' as const },
    { code: 'ar', nativeName: 'العربية', direction: 'rtl' as const },
];

describe('generated catalogs', () => {
    it('render converted Laravel placeholders', () => {
        const { global } = createAppI18n('en', 'en', locales);

        expect(global.t('app.home.welcome', { name: 'Sara' })).toBe('Welcome, Sara');

        global.locale.value = 'ar';
        expect(global.t('app.home.welcome', { name: 'سارة' })).toBe('أهلًا سارة');
    });

    it('select English plural forms like Laravel (one|other)', () => {
        const { global } = createAppI18n('en', 'en', locales);

        expect(global.t('app.home.favorites_count', { count: 1 }, 1)).toBe('1 favourite');
        expect(global.t('app.home.favorites_count', { count: 0 }, 0)).toBe('0 favourites');
        expect(global.t('app.home.favorites_count', { count: 5 }, 5)).toBe('5 favourites');
    });

    it('select all six Arabic plural forms like Laravel (zero|one|two|few|many|other)', () => {
        const { global } = createAppI18n('ar', 'en', locales);
        const forms = ar.messages.app.home.favorites_count.split(' | ');
        const t = (n: number) => global.t('app.home.favorites_count', { count: n }, n);

        expect(t(0)).toBe(forms[0]);
        expect(t(1)).toBe(forms[1]);
        expect(t(2)).toBe(forms[2]);
        expect(t(3)).toBe('3 عقارات مفضلة');
        expect(t(11)).toBe('11 عقارًا مفضلًا');
        expect(t(100)).toBe('100 عقار مفضل');
    });

    it('fall back to English for keys missing in Arabic', () => {
        const i18n = createAppI18n('ar', 'en', locales);
        i18n.global.mergeLocaleMessage('en', { only_en: 'English only' });

        expect(i18n.global.t('only_en')).toBe('English only');
    });

    it('bundle the same keys for every shipped locale', () => {
        const keys = (tree: Record<string, unknown>, prefix = ''): string[] =>
            Object.entries(tree).flatMap(([key, value]) =>
                typeof value === 'object' && value !== null
                    ? keys(value as Record<string, unknown>, `${prefix}${key}.`)
                    : [`${prefix}${key}`],
            );

        const english = keys(en.messages).filter((key) => !key.startsWith('validation.custom.'));

        expect(english.filter((key) => !keys(ar.messages).includes(key))).toEqual([]);
    });
});

describe('escaped literals emitted by CatalogConverter', () => {
    it('render as the original characters', () => {
        // Same escaping the PHP converter produces for @ { } $ |
        const i18n = createI18n({
            legacy: false,
            locale: 'en',
            messages: { en: { sample: "Email {'@'} {name} {'{'}x{'}'} costs {'$'}5 a{'|'}b" } },
        });

        expect(i18n.global.t('sample', { name: 'Starter' })).toBe('Email @ Starter {x} costs $5 a|b');
    });
});

describe('createPluralRule', () => {
    it('falls back to the first form when a message has fewer forms than the locale', () => {
        const rule = createPluralRule('ar');

        expect(rule(5, 2)).toBe(0);
        expect(rule(1, 6)).toBe(1);
    });
});
