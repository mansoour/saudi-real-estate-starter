/**
 * Plural form selection matching Laravel's MessageSelector for supported locales.
 *
 * Catalog plural strings list their forms in CLDR category order
 * (zero, one, two, few, many, other — only the categories the locale uses).
 * Laravel picks the same index for en and ar; when a message has fewer forms
 * than the locale defines, Laravel falls back to the first form, and so do we.
 */
const CLDR_ORDER: Intl.LDMLPluralRule[] = ['zero', 'one', 'two', 'few', 'many', 'other'];

export function createPluralRule(locale: string) {
    const rules = new Intl.PluralRules(locale);
    const categories = CLDR_ORDER.filter((category) =>
        rules.resolvedOptions().pluralCategories.includes(category),
    );

    return (choice: number, choicesLength: number): number => {
        const index = categories.indexOf(rules.select(Math.abs(choice)));

        return index >= 0 && index < choicesLength ? index : 0;
    };
}

export function pluralRulesFor(locales: string[]): Record<string, ReturnType<typeof createPluralRule>> {
    return Object.fromEntries(locales.map((locale) => [locale, createPluralRule(locale)]));
}
