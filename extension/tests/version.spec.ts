import { describe, expect, it } from 'vitest';
import { isNewMajor, isOlder, prefersArabic } from '../src/shared/version';

describe('versions', () => {
    it('knows when the store has a newer version', () => {
        expect(isOlder('0.1.0', '1.0.0')).toBe(true);
        expect(isOlder('1.0.0', '1.0.0')).toBe(false);
        expect(isOlder('1.0.10', '1.0.9')).toBe(false);
        expect(isOlder('1.0.0', null)).toBe(false);
    });

    it('opens pages in Arabic when Chrome or the reading languages include it', () => {
        expect(prefersArabic('ar', [])).toBe(true);
        expect(prefersArabic('en-US', ['en-US', 'ar-SA'])).toBe(true);
        expect(prefersArabic('en-GB', ['en-GB', 'fr'])).toBe(false);
    });

    it('shows what is new only for a new major version', () => {
        expect(isNewMajor('0.1.0', '1.0.0')).toBe(true);
        expect(isNewMajor('1.0.0', '1.1.0')).toBe(false);
        expect(isNewMajor(undefined, '1.0.0')).toBe(false);
    });
});
