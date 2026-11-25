/** 0.1.0 < 0.2.0: is the latest version newer than this one? */
export function isOlder(version: string, latest: string | null | undefined): boolean {
    if (!latest) {
        return false;
    }
    const a = version.split('.').map(Number);
    const b = latest.split('.').map(Number);
    for (let i = 0; i < 3; i++) {
        if ((a[i] ?? 0) !== (b[i] ?? 0)) {
            return (a[i] ?? 0) < (b[i] ?? 0);
        }
    }

    return false;
}

/** 0.9.0 → 1.0.0: a new major version, worth showing what is new. */
export function isNewMajor(previous: string | undefined, current: string): boolean {
    return previous !== undefined && Number(previous.split('.')[0] ?? 0) < Number(current.split('.')[0] ?? 0);
}

/** Chrome in Arabic, or Arabic among the languages the person reads websites in. */
export function prefersArabic(chromeLanguage: string, readsIn: string[]): boolean {
    return [chromeLanguage, ...readsIn].some((code) => code.toLowerCase().startsWith('ar'));
}
