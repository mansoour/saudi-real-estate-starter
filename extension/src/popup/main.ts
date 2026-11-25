import { SAAS_ORIGIN } from '../config';
import { createApi, ExtensionApiError, type ExtensionAlerts, type ExtensionHome, type ExtensionSession, type ExtensionUsage } from '../shared/api';
import { BUNDLED, createTranslator, directionOf, isCurrentCatalog, pickLocale, type Translate } from '../shared/i18n';
import { storage, type PendingPairing } from '../shared/storage';
import { isOlder } from '../shared/version';
import { icon, type IconName } from './icons';

/**
 * The extension's popup: linking this browser to an account (device-code pairing, ADR-011),
 * then the member's getting-started steps, their notifications, what they used of their plan,
 * and their account. Everything it shows comes from /api/v1/extension/* with the scoped token.
 */
type View =
    | { name: 'loading' }
    | { name: 'disconnected'; notice: string | null }
    | { name: 'pairing'; pairing: PendingPairing; expired: boolean; error: string | null }
    | { name: 'connected'; session: ExtensionSession; notice: string | null }
    | { name: 'outdated'; minimum: string; storeUrl: string | null };

const TABS = ['home', 'usage', 'account'] as const;
type Tab = (typeof TABS)[number] | 'alerts';
const TAB_ICONS: Record<(typeof TABS)[number], IconName> = { home: 'journey', usage: 'gauge', account: 'account' };

const LOCALE_PREF = 'saas.locale';
const ALERTS_MUTED = 'saas.alertsMuted';

const app = document.getElementById('app') as HTMLElement;
let locale = pickLocale(chrome.i18n.getUILanguage());
let t: Translate = createTranslator(BUNDLED[locale]?.messages ?? {});
let view: View = { name: 'loading' };
let tab: Tab = 'home';
let busy = false;
let copied = false;
let pollTimer: number | undefined;
let settingsOpen = false;
let localePref: 'auto' | 'ar' | 'en' = 'auto';
let alertsMuted = false;
let home: ExtensionHome | null = null;
let usage: ExtensionUsage | null = null;
let alerts: ExtensionAlerts | null = null;

const api = createApi({ origin: SAAS_ORIGIN, getToken: () => storage.token(), getLocale: () => locale });

// ---------------------------------------------------------------- rendering helpers

type Child = Node | string | null | false | undefined;

function h<K extends keyof HTMLElementTagNameMap>(tag: K, attrs: Record<string, unknown> = {}, ...children: Child[]): HTMLElementTagNameMap[K] {
    const element = document.createElement(tag);

    for (const [name, value] of Object.entries(attrs)) {
        if (value === undefined || value === null || value === false) {
            continue;
        }
        if (name.startsWith('on') && typeof value === 'function') {
            element.addEventListener(name.slice(2).toLowerCase(), value as EventListener);
        } else if (name in element && typeof value !== 'string') {
            (element as unknown as Record<string, unknown>)[name] = value;
        } else {
            element.setAttribute(name, value === true ? '' : String(value));
        }
    }

    for (const child of children) {
        if (child !== null && child !== undefined && child !== false) {
            element.append(child);
        }
    }

    return element;
}

function spinner(size = 16): HTMLElement {
    return h('span', { class: 'spinner', style: `inline-size:${size}px;block-size:${size}px`, 'aria-hidden': 'true' });
}

function btn(label: string, iconName: IconName, onClick: () => void, variant = '', attrs: Record<string, unknown> = {}): HTMLButtonElement {
    const { loading, ...rest } = attrs;

    return h('button', { type: 'button', class: ['btn', variant, loading ? 'is-loading' : ''].filter(Boolean).join(' '), onClick, 'aria-busy': loading ? 'true' : undefined, ...rest },
        loading ? spinner() : icon(iconName), h('span', {}, label));
}

/** A link styled as a button, opening the site in a new tab. */
function linkBtn(label: string, iconName: IconName, href: string, variant = '', attrs: Record<string, unknown> = {}): HTMLAnchorElement {
    return h('a', { href, target: '_blank', rel: 'noopener', class: ['btn', variant].filter(Boolean).join(' '), ...attrs }, icon(iconName), h('span', {}, label));
}

function iconBtn(name: IconName, label: string, onClick: () => void, active = false, count = 0, attrs: Record<string, unknown> = {}): HTMLButtonElement {
    return h('button', { type: 'button', class: active ? 'icon-btn active' : 'icon-btn', 'aria-label': label, title: label, onClick, ...attrs },
        icon(name, 16), count > 0 ? h('span', { class: 'count' }, count > 99 ? '99+' : String(count)) : null);
}

function heading(iconName: IconName, text: string, extra: Child = null): HTMLElement {
    return h('div', { class: 'heading' }, h('h2', {}, icon(iconName, 16), h('span', {}, text)), extra);
}

const errorText = (error: unknown): string => {
    if (error instanceof ExtensionApiError && error.code === 'extension_outdated') {
        blockOutdated(error);
    }

    return t(`errors.${error instanceof ExtensionApiError ? error.code : 'server_error'}`);
};

/** Shows the update screen and keeps the icon marked until the extension is updated. */
function blockOutdated(error: ExtensionApiError): void {
    view = { name: 'outdated', minimum: error.params.minimum ?? '', storeUrl: error.params.store_url || null };
    settingsOpen = false;
    void chrome.action.setBadgeText({ text: '!' }).catch(() => undefined);
    queueMicrotask(render);
}

const time = (iso: string): string => new Intl.DateTimeFormat(locale, { timeStyle: 'short' }).format(new Date(iso));
const date = (value: string): string => new Intl.DateTimeFormat(locale, { dateStyle: 'medium' }).format(new Date(value.length === 10 ? `${value}T12:00:00` : value));
const number = (value: number): string => new Intl.NumberFormat(locale).format(value);

// ---------------------------------------------------------------- rendering

function render(): void {
    document.documentElement.lang = locale;
    document.documentElement.dir = directionOf(locale);
    const unread = alerts?.unread ?? home?.unread ?? 0;
    const connected = view.name === 'connected';

    const header = h('header', { class: 'top' },
        h('img', { src: 'icons/icon-32.png', alt: '', class: 'logo-mark', width: 24, height: 24 }),
        h('strong', { class: 'brand' }, t('extension.title')),
        h('span', { class: 'spacer' }),
        connected ? iconBtn('bell', t('extension.tabs.alerts'), () => setTab('alerts'), tab === 'alerts' && !settingsOpen, unread, { 'data-test': 'bell' }) : null,
        iconBtn('settings', t('extension.settings.title'), () => { settingsOpen = !settingsOpen; render(); }, settingsOpen, 0, { 'data-test': 'settings' }),
    );
    const nav = connected && !settingsOpen
        ? h('nav', { class: 'tabs', role: 'tablist', 'aria-label': t('extension.title') },
            ...TABS.map((name) => h('button', { type: 'button', role: 'tab', class: name === tab ? 'active' : '', 'aria-selected': String(name === tab), onClick: () => setTab(name), 'data-test': `tab-${name}` },
                icon(TAB_ICONS[name], 16),
                h('span', {}, t(`extension.tabs.${name}`)),
            )))
        : null;
    const content = h('div', { class: 'content' }, ...(settingsOpen ? settingsBody() : body()).filter((child): child is Node | string => child !== null && child !== undefined && child !== false));
    const footer = h('footer', { class: 'foot' },
        h('nav', { class: 'foot-links', 'aria-label': t('extension.footer_links.label') },
            linkBtn(t('extension.footer_links.website'), 'globe', SAAS_ORIGIN, 'ghost small'),
            linkBtn(t('extension.footer_links.privacy'), 'shield', `${SAAS_ORIGIN}/privacy`, 'ghost small'),
            linkBtn(t('extension.footer_links.terms'), 'terms', `${SAAS_ORIGIN}/terms`, 'ghost small'),
            linkBtn(t('extension.footer_links.support'), 'support', `${SAAS_ORIGIN}/contact`, 'ghost small'),
        ),
        h('p', {}, t('extension.footer', { year: new Date().getFullYear() })),
        h('p', { class: 'version' }, t('extension.account.version', { version: chrome.runtime.getManifest().version })),
    );
    app.replaceChildren(...[header, nav, content, footer].filter((node): node is HTMLElement => node !== null));
}

/** Settings: the extension's language and its desktop alerts. */
function settingsBody(): Child[] {
    const choice = (value: 'auto' | 'ar' | 'en') => h('label', { class: 'choice' },
        h('input', { type: 'radio', name: 'locale', value, checked: localePref === value, onChange: () => void setLocalePref(value) }),
        h('span', {}, t(`extension.settings.languages.${value}`)),
    );

    return [
        heading('settings', t('extension.settings.title'), iconBtn('back', t('extension.settings.back'), () => { settingsOpen = false; render(); })),
        h('section', { class: 'card' },
            h('h3', {}, icon('languages', 15), t('extension.settings.language')),
            h('div', { class: 'choices', role: 'radiogroup' }, choice('auto'), choice('ar'), choice('en')),
        ),
        h('section', { class: 'card' },
            h('h3', {}, icon('bell', 15), t('extension.settings.alerts')),
            h('label', { class: 'choice' },
                h('input', { type: 'checkbox', checked: !alertsMuted, onChange: (event: Event) => void setAlertsMuted(!(event.target as HTMLInputElement).checked), 'data-test': 'alerts-toggle' }),
                h('span', {}, t('extension.settings.alerts_on')),
            ),
            h('p', { class: 'muted' }, t('extension.settings.alerts_hint')),
        ),
    ];
}

function body(): Child[] {
    switch (view.name) {
        case 'loading':
            return [h('p', { class: 'muted', role: 'status' }, '…')];

        case 'disconnected':
            return [
                view.notice ? h('p', { class: 'notice', role: 'alert' }, view.notice) : null,
                h('section', { class: 'card hero' },
                    h('span', { class: 'hero-icon' }, icon('link', 22)),
                    h('h2', {}, t('extension.connect.title')),
                    h('p', { class: 'muted' }, t('extension.connect.intro')),
                    btn(t('extension.connect.button'), 'link', () => void startPairing(), 'accent wide', { disabled: busy, loading: busy }),
                ),
            ];

        case 'pairing': {
            const { pairing, expired, error } = view;

            return [
                heading('link', t('extension.connect.code_title')),
                expired ? h('p', { class: 'notice', role: 'alert' }, t('extension.connect.expired')) : h('div', { class: 'code-row' },
                    h('div', { class: 'code', 'data-test': 'code' }, pairing.user_code),
                    btn(copied ? t('extension.connect.copied') : t('extension.connect.copy'), copied ? 'check' : 'copy', () => void copyCode(pairing.user_code), copied ? 'accent' : 'secondary', { 'data-test': 'copy-code' }),
                ),
                expired ? null : h('p', { class: 'muted' }, t('extension.connect.code_help')),
                expired ? null : h('p', { class: 'muted', role: 'status' }, t('extension.connect.waiting', { time: time(pairing.expires_at) })),
                error ? h('p', { class: 'error', role: 'alert' }, error) : null,
                h('div', { class: 'row' },
                    expired
                        ? btn(t('extension.connect.new_code'), 'sync', () => void startPairing())
                        : btn(t('extension.connect.open_site'), 'external', () => void chrome.tabs.create({ url: pairing.approve_url }), 'accent'),
                    btn(t('extension.connect.cancel'), 'back', () => void cancelPairing(), 'ghost'),
                ),
            ];
        }

        case 'connected':
            return [view.notice ? h('p', { class: 'notice', role: 'alert' }, view.notice) : null, ...tabBody(view)];

        case 'outdated':
            return [
                h('section', { class: 'card hero', 'data-test': 'outdated' },
                    h('span', { class: 'hero-icon danger' }, icon('alert', 22)),
                    h('h2', {}, t('extension.outdated.title')),
                    h('p', { class: 'muted' }, t('extension.outdated.text', { version: chrome.runtime.getManifest().version, minimum: view.minimum })),
                    view.storeUrl ? linkBtn(t('extension.account.update'), 'download', view.storeUrl, 'accent wide') : null,
                ),
            ];
    }
}

function tabBody(state: Extract<View, { name: 'connected' }>): Child[] {
    switch (tab) {
        case 'home':
            return homeBody();
        case 'alerts':
            return alertsBody();
        case 'usage':
            return usageBody();
        case 'account':
            return accountBody(state);
    }
}

/** The getting-started steps, the current one marked, each opening its page on the site. */
function homeBody(): Child[] {
    if (!home) {
        return [h('p', { class: 'muted', role: 'status' }, '…')];
    }
    const version = chrome.runtime.getManifest().version;

    return [
        isOlder(version, home.version.latest) ? h('div', { class: 'notice row spread', 'data-test': 'update' },
            h('span', {}, t('extension.account.update_available', { version: home.version.latest ?? '' })),
            home.version.store_url ? linkBtn(t('extension.account.update'), 'download', home.version.store_url, 'accent small') : null) : null,
        heading('journey', t('extension.path.title')),
        h('p', { class: 'muted lead' }, t('extension.path.intro')),
        h('ol', { class: 'steps', 'data-test': 'steps' },
            ...home.steps.map((step, index) => h('li', { class: ['step', step.done ? 'done' : '', index === home?.current ? 'current' : ''].filter(Boolean).join(' ') },
                h('span', { class: 'num', 'aria-hidden': 'true' }, step.done ? icon('check', 14) : String(index + 1)),
                h('span', { class: 'text' },
                    h('strong', {}, step.title, index === home?.current ? h('span', { class: 'here' }, t('extension.path.here')) : null),
                    h('small', {}, step.done ? t('extension.path.done') : t('extension.path.todo')),
                ),
                h('a', { href: step.url, target: '_blank', rel: 'noopener', class: 'icon-btn small', 'aria-label': `${t('extension.path.open')}: ${step.title}`, title: t('extension.path.open') }, icon('external', 15)),
            )),
        ),
        linkBtn(t('extension.account.open_site'), 'home', `${SAAS_ORIGIN}/app`, 'wide'),
    ];
}

function alertsBody(): Child[] {
    if (!alerts) {
        return [h('p', { class: 'muted', role: 'status' }, '…')];
    }

    return [
        heading('bell', t('extension.alerts.title'), alerts.unread > 0 ? btn(t('extension.alerts.mark_read'), 'check', () => void readAlerts(), 'ghost small') : null),
        alerts.alerts ? null : h('p', { class: 'muted' }, t('extension.alerts.off')),
        alerts.items.length === 0
            ? h('p', { class: 'muted' }, t('extension.alerts.none'))
            : h('ul', { class: 'list', 'data-test': 'alerts' }, ...alerts.items.map((item) => h('li', { class: item.read ? '' : 'unread' },
                h('strong', {}, item.title),
                item.body ? h('small', {}, item.body) : null,
                h('span', { class: 'row spread' },
                    h('small', {}, item.ago),
                    item.url ? h('a', { href: new URL(item.url, SAAS_ORIGIN).href, target: '_blank', rel: 'noopener', class: 'icon-btn small', 'aria-label': t('extension.path.open') }, icon('external', 14)) : null,
                ),
            ))),
        linkBtn(t('extension.alerts.open_all'), 'external', `${SAAS_ORIGIN}/notifications`, 'secondary wide'),
    ];
}

/** The plan and what is used of each limit, as on the usage page. */
function usageBody(): Child[] {
    if (!usage) {
        return [heading('gauge', t('extension.usage.title')), h('p', { class: 'muted', role: 'status' }, t('extension.loading.wait'))];
    }

    return [
        heading('gauge', t('extension.usage.title')),
        h('p', { class: 'muted lead' }, t('extension.usage.intro')),
        h('section', { class: 'usage-plan', 'data-test': 'usage-plan' },
            h('div', { class: 'usage-plan-head' }, icon('crown', 18), h('span', {}, t('extension.usage.plan'))),
            h('div', { class: 'usage-plan-row' },
                h('strong', { class: 'usage-plan-name' }, usage.plan ?? '—'),
                usage.period ? h('span', { class: 'usage-plan-period', 'data-test': 'plan-period' }, icon('sync', 12), usage.period) : null,
            ),
            h('span', { class: 'usage-period' }, icon('clock', 12), t('extension.usage.cycle', { start: date(usage.cycle.start), end: date(usage.cycle.end) })),
            linkBtn(t('extension.usage.upgrade'), 'sparkles', `${SAAS_ORIGIN}/pricing`, 'small plan-upgrade'),
        ),
        h('ul', { class: 'usage-list', 'data-test': 'usage-rows' },
            ...usage.rows.map((row) => {
                const full = row.limit !== null && row.used >= row.limit;
                const pill = !row.included
                    ? h('span', { class: 'usage-pill off' }, t('extension.usage.not_included'))
                    : row.limit === null
                        ? h('span', { class: 'usage-pill accent' }, t('extension.usage.unlimited', { used: number(row.used) }))
                        : h('span', { class: `usage-pill${full ? ' full' : ''}` }, t('extension.usage.of', { used: number(row.used), limit: number(row.limit) }));

                return h('li', { class: ['card', 'usage-row', row.included ? '' : 'off', full ? 'full' : ''].filter(Boolean).join(' '), 'data-test': `usage-${row.code}` },
                    h('div', { class: 'usage-row-head' },
                        h('span', { class: 'usage-icon', 'aria-hidden': 'true' }, icon('sparkles', 15)),
                        h('span', { class: 'usage-row-text' }, h('strong', {}, row.name), h('small', {}, t(`extension.usage.${row.meter}`))),
                        pill,
                    ),
                    row.included && row.limit !== null
                        ? h('span', { class: 'bar', role: 'progressbar', 'aria-valuemin': '0', 'aria-valuemax': String(row.limit), 'aria-valuenow': String(row.used) }, h('span', { style: `inline-size:${row.percent ?? 0}%` }))
                        : null,
                    row.included && row.resets_on && row.meter !== 'monthly' ? h('small', { class: 'muted' }, t('extension.usage.resets_on', { date: date(row.resets_on) })) : null,
                    full ? h('small', { class: 'warn' }, t('extension.usage.full')) : null,
                    usage?.buys_extra && row.included && row.limit !== null ? linkBtn(t('extension.usage.buy_more'), 'external', `${SAAS_ORIGIN}/extra-uses#${row.code}`, 'small secondary') : null,
                );
            })),
        linkBtn(t('extension.usage.open'), 'external', `${SAAS_ORIGIN}/usage`, 'secondary wide'),
    ];
}

/** The shortcut that opens the extension, as Chrome shows it; read once when the popup opens. */
let shortcut: string | null = null;
void chrome.commands?.getAll().then((commands) => {
    shortcut = commands.find((command) => command.name === '_execute_action')?.shortcut || null;
}).catch(() => undefined);

function accountBody(state: Extract<View, { name: 'connected' }>): Child[] {
    const version = chrome.runtime.getManifest().version;
    const latest = home?.version.latest ?? null;

    return [
        heading('account', t('extension.tabs.account')),
        h('section', { class: 'card' },
            h('p', { class: 'strong' }, t('extension.account.signed_in', { name: state.session.user.name })),
            home?.version.linked_at ? h('p', { class: 'muted' }, t('extension.account.linked_since', { date: date(home.version.linked_at) })) : null,
            h('p', { class: 'muted' }, t('extension.account.version', { version }), ' · ',
                isOlder(version, latest) ? t('extension.account.update_available', { version: latest ?? '' }) : t('extension.account.up_to_date')),
            isOlder(version, latest) && home?.version.store_url ? linkBtn(t('extension.account.update'), 'download', home.version.store_url, 'accent wide') : null,
            shortcut ? h('p', { class: 'muted', 'data-test': 'shortcut' }, icon('keyboard', 13), ' ', t('extension.account.shortcut', { keys: shortcut })) : null,
        ),
        h('div', { class: 'stack' },
            home?.video_url ? linkBtn(t('extension.account.video'), 'play', home.video_url, 'secondary wide') : null,
            linkBtn(t('extension.account.open_site'), 'home', `${SAAS_ORIGIN}/app`, 'wide'),
            linkBtn(t('extension.account.devices'), 'devices', `${SAAS_ORIGIN}/app/devices`, 'secondary wide'),
            btn(t('extension.account.disconnect'), 'logout', () => void disconnect(), 'danger wide'),
        ),
    ];
}

// ---------------------------------------------------------------- actions

function setView(next: View): void {
    view = next;
    render();
}

function setTab(next: Tab): void {
    tab = next;
    settingsOpen = false;
    render();
    if (next === 'alerts') {
        void loadAlerts();
    }
    if (next === 'usage') {
        void loadUsage();
    }
}

async function copyCode(code: string): Promise<void> {
    try {
        await navigator.clipboard.writeText(code);
        copied = true;
        render();
        window.setTimeout(() => { copied = false; render(); }, 2000);
    } catch {
        // Clipboard unavailable: the code stays on screen to type.
    }
}

async function useCatalog(next: string): Promise<void> {
    locale = pickLocale(next);
    const stored = await storage.catalog(locale);
    // A catalog saved from an older server is not used: the bundled strings are newer.
    const cached = stored && isCurrentCatalog(stored.messages, locale) ? stored : null;
    const bundled = BUNDLED[locale];
    t = createTranslator(cached?.messages ?? bundled?.messages ?? {}, undefined, bundled?.messages ?? {});
    render();

    // A newer published catalog replaces the bundled strings; offline, the bundled ones stay.
    try {
        const current = cached?.version ?? bundled?.version ?? '';
        const response = await fetch(`${SAAS_ORIGIN}/api/v1/catalogs/${locale}`, { headers: { Accept: 'application/json', 'If-None-Match': `"${current}"` }, credentials: 'omit' });

        if (response.status === 200) {
            const { data } = (await response.json()) as { data: { version: string; messages: Record<string, unknown> } };
            const messages = { extension: data.messages.extension, errors: data.messages.errors };
            if (isCurrentCatalog(messages, locale)) {
                await storage.setCatalog({ locale, version: data.version, messages });
                t = createTranslator(messages, undefined, bundled?.messages ?? {});
                render();
            }
        }
    } catch {
        // Offline or server unavailable: keep the strings already shown.
    }
}

async function setLocalePref(value: 'auto' | 'ar' | 'en'): Promise<void> {
    localePref = value;
    await chrome.storage.local.set({ [LOCALE_PREF]: value });
    await useCatalog(value === 'auto' ? chrome.i18n.getUILanguage() : value);
}

async function setAlertsMuted(muted: boolean): Promise<void> {
    alertsMuted = muted;
    await chrome.storage.local.set({ [ALERTS_MUTED]: muted });
    render();
}

async function startPairing(): Promise<void> {
    busy = true;
    render();

    try {
        const started = await api.startPairing(chrome.runtime.getManifest().version, navigator.platform || null);
        const pairing: PendingPairing = {
            pairing_id: started.pairing_id,
            user_code: started.user_code,
            secret: started.secret,
            expires_at: started.expires_at,
            interval: started.interval,
            approve_url: started.approve_url,
        };
        await storage.setPairing(pairing);
        setView({ name: 'pairing', pairing, expired: false, error: null });
        schedulePoll(pairing);
    } catch (error) {
        setView({ name: 'disconnected', notice: errorText(error) });
    } finally {
        busy = false;
        render();
    }
}

function schedulePoll(pairing: PendingPairing): void {
    window.clearTimeout(pollTimer);
    pollTimer = window.setTimeout(() => void poll(pairing), Math.max(2, pairing.interval) * 1000);
}

async function poll(pairing: PendingPairing): Promise<void> {
    if (new Date(pairing.expires_at).getTime() <= Date.now()) {
        await storage.setPairing(null);
        setView({ name: 'pairing', pairing, expired: true, error: null });

        return;
    }

    try {
        const result = await api.pollPairing(pairing.pairing_id, pairing.secret);

        if (result.status === 'approved') {
            await storage.setToken(result.token);
            await loadAccount();

            return;
        }

        schedulePoll(pairing);
    } catch (error) {
        if (error instanceof ExtensionApiError && (error.status === 410 || error.status === 404)) {
            await storage.setPairing(null);
            setView({ name: 'pairing', pairing, expired: true, error: null });

            return;
        }

        // Network hiccup: show it and keep waiting.
        setView({ name: 'pairing', pairing, expired: false, error: errorText(error) });
        schedulePoll(pairing);
    }
}

async function cancelPairing(): Promise<void> {
    window.clearTimeout(pollTimer);
    await storage.setPairing(null);
    setView({ name: 'disconnected', notice: null });
}

/** A revoked or expired token: forget everything personal and ask to connect again. */
async function signedOut(): Promise<void> {
    await storage.clearAccount();
    setView({ name: 'disconnected', notice: t('extension.connect.expired') });
}

async function loadAccount(): Promise<void> {
    try {
        const session = await api.session();
        await useCatalog(localePref !== 'auto' ? localePref : session.user.locale ?? locale);
        const notice = session.user.email_verified ? null : t('extension.account.unverified');
        setView({ name: 'connected', session, notice });

        if (session.user.email_verified) {
            await loadHome();
            render();
            void loadAlerts();
        }
    } catch (error) {
        if (error instanceof ExtensionApiError && error.status === 401) {
            await signedOut();

            return;
        }
        if (error instanceof ExtensionApiError && error.code === 'extension_outdated') {
            blockOutdated(error);

            return;
        }
        setView({ name: 'disconnected', notice: errorText(error) });
    }
}

async function disconnect(): Promise<void> {
    try {
        await api.signOut();
    } catch {
        // Already revoked or offline: the local copy is removed either way.
    }
    await storage.clearAccount();
    setView({ name: 'disconnected', notice: null });
}

async function loadHome(): Promise<void> {
    try {
        home = await api.home();
    } catch {
        home = null;
    }
}

async function loadUsage(): Promise<void> {
    try {
        usage = await api.usage();
    } catch {
        usage = null;
    }
    render();
}

/** The unread count on the extension's icon, as in the popup. */
async function showUnreadOnIcon(): Promise<void> {
    const unread = alerts?.unread ?? 0;
    await chrome.action.setBadgeText({ text: unread > 0 ? (unread > 99 ? '99+' : String(unread)) : '' }).catch(() => undefined);
}

async function loadAlerts(): Promise<void> {
    try {
        alerts = await api.notifications();
        await showUnreadOnIcon();
    } catch {
        alerts = null;
    }
    render();
}

async function readAlerts(): Promise<void> {
    await api.readNotifications().catch(() => undefined);
    await loadAlerts();
}

async function start(): Promise<void> {
    const prefs = await chrome.storage.local.get([LOCALE_PREF, ALERTS_MUTED]);
    localePref = (prefs[LOCALE_PREF] as 'auto' | 'ar' | 'en' | undefined) ?? 'auto';
    alertsMuted = prefs[ALERTS_MUTED] === true;
    if (localePref !== 'auto') {
        locale = pickLocale(localePref);
        t = createTranslator(BUNDLED[locale]?.messages ?? {});
    }
    render();

    if (await storage.token()) {
        await loadAccount();

        return;
    }

    void useCatalog(localePref !== 'auto' ? localePref : locale);
    const pairing = await storage.pairing();

    if (pairing && new Date(pairing.expires_at).getTime() > Date.now()) {
        setView({ name: 'pairing', pairing, expired: false, error: null });
        void poll(pairing);

        return;
    }

    await storage.setPairing(null);
    setView({ name: 'disconnected', notice: null });
}

void start();
