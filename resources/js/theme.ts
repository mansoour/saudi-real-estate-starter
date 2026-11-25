/**
 * Light/dark theme switching, shared by Blade pages and the Vue app. The page head applies
 * the theme before paint and records whether visitors may switch (Settings → Appearance)
 * and the default on <html data-theme-switchable data-theme-default>.
 */
export type ThemeChoice = 'light' | 'dark' | 'system';

export const THEME_CHOICES: ThemeChoice[] = ['light', 'dark', 'system'];
const STORAGE_KEY = 'theme';

const root = () => document.documentElement;

export function themeSwitchable(): boolean {
    return root().dataset.themeSwitchable === '1';
}

export function currentTheme(): ThemeChoice {
    const fallback = (root().dataset.themeDefault as ThemeChoice | undefined) ?? 'light';

    try {
        const stored = localStorage.getItem(STORAGE_KEY) as ThemeChoice | null;

        return stored && THEME_CHOICES.includes(stored) ? stored : fallback;
    } catch {
        return fallback;
    }
}

function prefersDark(): boolean {
    return window.matchMedia?.('(prefers-color-scheme: dark)').matches ?? false;
}

/** What the page looks like now: a "device" choice resolves to light or dark. */
export function isDark(): boolean {
    return root().classList.contains('dark');
}

export function applyTheme(choice: ThemeChoice, remember = true): void {
    if (remember) {
        try {
            localStorage.setItem(STORAGE_KEY, choice);
        } catch {
            // Private browsing: the choice lasts for this page only.
        }
    }

    root().classList.toggle('dark', choice === 'dark' || (choice === 'system' && prefersDark()));
    window.dispatchEvent(new CustomEvent('themechange', { detail: choice }));
}

/** Keeps "device" in step with the device setting while the page is open. */
function followSystem(): void {
    window.matchMedia?.('(prefers-color-scheme: dark)').addEventListener('change', () => {
        if (themeSwitchable() && currentTheme() === 'system') {
            applyTheme('system', false);
        }
    });
}

/**
 * Wires every Blade switcher ([data-theme-switcher]): the button shows a sun or a moon for
 * how the page looks now and opens a menu of Light / Dark / Device with the choice checked.
 */
export function bindThemeButtons(): void {
    const switchers = Array.from(document.querySelectorAll<HTMLElement>('[data-theme-switcher]'));

    const render = () => {
        const choice = currentTheme();
        const dark = isDark();

        for (const switcher of switchers) {
            switcher.querySelectorAll<HTMLElement>('[data-theme-icon]').forEach((icon) => {
                icon.hidden = icon.dataset.themeIcon !== (dark ? 'dark' : 'light');
            });
            switcher.querySelectorAll<HTMLElement>('[data-theme-option]').forEach((option) => {
                option.setAttribute('aria-checked', String(option.dataset.themeOption === choice));
            });
        }
        document.querySelectorAll<HTMLElement>('[data-theme-dark-switch]').forEach((toggle) => toggle.setAttribute('aria-checked', String(dark)));
    };

    document.querySelectorAll<HTMLElement>('[data-theme-dark-switch]').forEach((toggle) => {
        toggle.addEventListener('click', () => applyTheme(isDark() ? 'light' : 'dark'));
    });

    for (const switcher of switchers) {
        const button = switcher.querySelector<HTMLButtonElement>('[data-theme-toggle]');
        const menu = switcher.querySelector<HTMLElement>('[data-theme-menu]');
        const close = () => {
            if (menu) {
                menu.hidden = true;
            }
            button?.setAttribute('aria-expanded', 'false');
        };

        button?.addEventListener('click', () => {
            const opening = menu?.hidden ?? false;

            if (menu) {
                menu.hidden = !opening;
            }
            button.setAttribute('aria-expanded', String(opening));
        });
        switcher.querySelectorAll<HTMLElement>('[data-theme-option]').forEach((option) => {
            option.addEventListener('click', () => {
                applyTheme(option.dataset.themeOption as ThemeChoice);
                close();
                button?.focus();
            });
        });
        document.addEventListener('click', (event) => {
            if (!switcher.contains(event.target as Node)) {
                close();
            }
        });
        switcher.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                close();
                button?.focus();
            }
        });
    }

    window.addEventListener('themechange', render);
    render();
    followSystem();
}
