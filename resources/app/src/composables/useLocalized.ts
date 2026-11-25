import { useI18n } from 'vue-i18n';

/** A text kept in several languages, by locale code. */
export type Bilingual = Record<string, string | null | undefined>;

/**
 * Picks the interface language from multilingual data, falling back to English, and
 * formats dates, numbers, lists and country and language names for the current locale.
 */
export function useLocalized() {
    const { locale } = useI18n();

    // Interface language, then English, then whatever the source gave.
    const text = (value: Bilingual | null | undefined): string =>
        value ? value[locale.value] || value.en || Object.values(value).find((v): v is string => typeof v === 'string' && v !== '') || '' : '';

    const date = (iso: string): string => new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium' }).format(new Date(iso));

    const country = (code: string): string => {
        try {
            return new Intl.DisplayNames([locale.value], { type: 'region' }).of(code) ?? code;
        } catch {
            return code;
        }
    };

    const language = (code: string): string => {
        try {
            return new Intl.DisplayNames([locale.value], { type: 'language' }).of(code) ?? code;
        } catch {
            return code;
        }
    };

    const number = (value: number): string => new Intl.NumberFormat(locale.value).format(value);

    const list = (items: string[]): string => new Intl.ListFormat(locale.value, { type: 'conjunction' }).format(items);

    return { text, date, country, language, number, list };
}
