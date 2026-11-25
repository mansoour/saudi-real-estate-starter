import { SAAS_ORIGIN } from '../config';
import { createApi, ExtensionApiError } from '../shared/api';
import { storage } from '../shared/storage';
import { checkForUpdate, LOCALE_PREF } from './lifecycle';

/**
 * Alerts: every 15 minutes the extension asks the site for the member's notifications, shows a
 * count on its icon and a desktop alert for each new one (at most three at a time). Nothing
 * runs before the extension is linked, and staff can switch alerts off in Settings.
 */
export const ALERTS_ALARM = 'saas-alerts';
const LAST_SEEN = 'saas.alertsSeenAt';
const URLS = 'saas.alertUrls';

/** The extension's own language (its settings), read before each check. */
let alertsLocale = chrome.i18n.getUILanguage().slice(0, 2);
const api = createApi({ origin: SAAS_ORIGIN, getToken: () => storage.token(), getLocale: () => alertsLocale });

export async function scheduleAlerts(): Promise<void> {
    await chrome.alarms.create(ALERTS_ALARM, { periodInMinutes: 15, delayInMinutes: 1 });
}

/** The language chosen in the extension's settings, or Chrome's. */
async function chosenLocale(): Promise<string> {
    const chosen = (await chrome.storage.local.get(LOCALE_PREF))[LOCALE_PREF] as string | undefined;

    return (chosen && chosen !== 'auto' ? chosen : chrome.i18n.getUILanguage()).slice(0, 2) === 'ar' ? 'ar' : 'en';
}

/** The icon's count: the unread alerts. */
export async function setCount(unread: number): Promise<void> {
    const text = unread > 99 ? '99+' : unread > 0 ? String(unread) : '';
    await chrome.action.setBadgeBackgroundColor({ color: '#4f46e5' });
    await chrome.action.setBadgeText({ text });
}

export async function checkAlerts(): Promise<void> {
    if (!(await storage.token())) {
        return;
    }

    alertsLocale = await chosenLocale();
    let data;
    try {
        data = await api.notifications();
    } catch (error) {
        if (error instanceof ExtensionApiError && error.code === 'extension_outdated') {
            await chrome.action.setBadgeBackgroundColor({ color: '#b91c1c' });
            await chrome.action.setBadgeText({ text: '!' });
        }
        return; // offline, unlinked or outdated: try again next time
    }

    // A newer version on the store: Chrome is asked for it now.
    void checkForUpdate(data.latest_version);


    if (!data.alerts) {
        await setCount(0);
        return;
    }
    await setCount(data.unread);

    const seen = ((await chrome.storage.local.get(LAST_SEEN))[LAST_SEEN] as string | undefined) ?? null;
    const newest = data.items.reduce((latest, item) => (item.created_at > latest ? item.created_at : latest), seen ?? '');
    await chrome.storage.local.set({ [LAST_SEEN]: newest });

    // The first check only remembers where things stand: no flood of old alerts.
    if (seen === null) {
        return;
    }

    // Desktop alerts can be switched off in the extension's settings; the count stays.
    if ((await chrome.storage.local.get('saas.alertsMuted'))['saas.alertsMuted'] === true) {
        return;
    }

    const fresh = data.items.filter((item) => !item.read && item.created_at > seen).slice(0, 3);
    const urls = ((await chrome.storage.session.get(URLS))[URLS] as Record<string, string> | undefined) ?? {};
    for (const item of fresh) {
        urls[item.id] = new URL(item.url ?? '/notifications', SAAS_ORIGIN).href;
        await chrome.notifications.create(item.id, { type: 'basic', iconUrl: 'icons/icon-128.png', title: item.title, message: item.body ?? '', priority: 0 });
    }
    await chrome.storage.session.set({ [URLS]: urls });
}

export async function openAlert(id: string): Promise<void> {
    const urls = ((await chrome.storage.session.get(URLS))[URLS] as Record<string, string> | undefined) ?? {};
    await chrome.tabs.create({ url: urls[id] ?? `${SAAS_ORIGIN}/notifications` });
    await chrome.notifications.clear(id);
}
