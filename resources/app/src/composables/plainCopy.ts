import { toRaw } from 'vue';

/**
 * A deep copy of a value that may be reactive, for editing as a draft. structuredClone
 * cannot copy Vue's proxies (nested dates, files and the like), so the raw value is copied.
 */
export function plainCopy<T>(value: T): T {
    return structuredClone(toRaw(value));
}
