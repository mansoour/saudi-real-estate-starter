import { SAAS_ORIGIN } from '../config';
import { isNewMajor, isOlder, prefersArabic } from '../shared/version';

/**
 * The extension's life on this browser: the welcome page when it is installed (how to link the
 * account), what is new after a major update, the "why did you remove it?" page when it is
 * removed, and a newer version applied as soon as Chrome has it instead of at the next restart.
 */
const UPDATE_CHECKED = 'saas.updateCheckedAt';
const UPDATE_CHECK_GAP_MS = 6 * 60 * 60 * 1000;

/**
 * The language the pages open in: the one chosen in the extension's settings; otherwise Arabic
 * when Chrome is in Arabic or Arabic is among the languages the person reads websites in (many
 * run Chrome in English and still read Arabic); otherwise English.
 */
export const LOCALE_PREF = 'saas.locale';

async function language(): Promise<string> {
    const chosen = (await chrome.storage.local.get(LOCALE_PREF))[LOCALE_PREF] as string | undefined;
    if (chosen && chosen !== 'auto') {
        return chosen.slice(0, 2) === 'ar' ? 'ar' : 'en';
    }
    const reads = await chrome.i18n.getAcceptLanguages().catch(() => [] as string[]);

    return prefersArabic(chrome.i18n.getUILanguage(), reads) ? 'ar' : 'en';
}

/** Where Chrome sends someone who removes the extension: a short, optional question. */
export async function setRemovalPage(): Promise<void> {
    const version = chrome.runtime.getManifest().version;
    await chrome.runtime.setUninstallURL(`${SAAS_ORIGIN}/chrome-extension/removed?v=${encodeURIComponent(version)}&lang=${await language()}`).catch(() => undefined);
}

/** A first install opens the welcome; a new major version opens what is new. */
export async function welcome(details: { reason: string; previousVersion?: string }): Promise<void> {
    const version = chrome.runtime.getManifest().version;
    if (details.reason === 'install') {
        await chrome.tabs.create({ url: `${SAAS_ORIGIN}/chrome-extension/welcome?lang=${await language()}` });
    } else if (details.reason === 'update' && isNewMajor(details.previousVersion, version)) {
        await chrome.tabs.create({ url: `${SAAS_ORIGIN}/chrome-extension/welcome?updated=${encodeURIComponent(version)}&lang=${await language()}` });
    }
}

/**
 * The site says a newer version is out: Chrome is asked to look now (at most every six hours),
 * rather than within the next few hours on its own.
 */
export async function checkForUpdate(latest: string | null | undefined): Promise<void> {
    if (!isOlder(chrome.runtime.getManifest().version, latest)) {
        return;
    }
    const checkedAt = ((await chrome.storage.local.get(UPDATE_CHECKED))[UPDATE_CHECKED] as number | undefined) ?? 0;
    if (Date.now() - checkedAt < UPDATE_CHECK_GAP_MS) {
        return;
    }
    await chrome.storage.local.set({ [UPDATE_CHECKED]: Date.now() });
    await chrome.runtime.requestUpdateCheck().catch(() => undefined);
}

/** The member switched the extension's language: the removal page follows it. */
export function followLanguage(): void {
    chrome.storage.onChanged.addListener((changes, area) => {
        if (area === 'local' && LOCALE_PREF in changes) {
            void setRemovalPage();
        }
    });
}

/** Chrome downloaded the new version: it starts now. */
export function applyUpdates(): void {
    chrome.runtime.onUpdateAvailable.addListener(() => chrome.runtime.reload());
}
