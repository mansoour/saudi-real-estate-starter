/**
 * The small part of the Chrome extension API this extension uses. Declared here
 * instead of adding @types/chrome as a dependency.
 */
declare namespace chrome {
    namespace storage {
        interface StorageArea {
            get(keys: string | string[]): Promise<Record<string, unknown>>;
            set(items: Record<string, unknown>): Promise<void>;
            remove(keys: string | string[]): Promise<void>;
        }
        const local: StorageArea;
        const session: StorageArea;
        const onChanged: { addListener(callback: (changes: Record<string, { newValue?: unknown }>, area: string) => void): void };
    }

    namespace tabs {
        interface Tab {
            id?: number;
            url?: string;
            active?: boolean;
            windowId?: number;
        }
        function query(query: { active: boolean; currentWindow: boolean }): Promise<Tab[]>;
        function create(properties: { url: string }): Promise<Tab>;
        function get(tabId: number): Promise<Tab>;
        const onActivated: { addListener(callback: (info: { tabId: number }) => void): void };
        const onUpdated: { addListener(callback: (tabId: number, info: { status?: string; url?: string }, tab: Tab) => void): void };
    }

    namespace permissions {
        function request(permissions: { origins: string[] }): Promise<boolean>;
        function contains(permissions: { origins: string[] }): Promise<boolean>;
    }

    namespace scripting {
        interface InjectionTarget {
            tabId: number;
            allFrames?: boolean;
            frameIds?: number[];
        }
        interface InjectionResult<T> {
            frameId: number;
            result?: T;
        }
        function executeScript(injection: { target: InjectionTarget; files: string[] }): Promise<InjectionResult<unknown>[]>;
        function executeScript<Args extends unknown[], R>(injection: {
            target: InjectionTarget;
            func: (...args: Args) => R;
            args?: Args;
        }): Promise<InjectionResult<Awaited<R>>[]>;
    }

    namespace i18n {
        function getUILanguage(): string;
        function getAcceptLanguages(): Promise<string[]>;
        function getMessage(name: string): string;
    }

    namespace runtime {
        function getManifest(): { version: string };
        const lastError: { message?: string } | undefined;
        function getURL(path: string): string;
        const onInstalled: { addListener(callback: (details: { reason: string; previousVersion?: string }) => void): void };
        function setUninstallURL(url: string): Promise<void>;
        function requestUpdateCheck(): Promise<{ status: string; version?: string }>;
        function reload(): void;
        const onUpdateAvailable: { addListener(callback: (details: { version: string }) => void): void };
        const onStartup: { addListener(callback: () => void): void };
        function sendMessage(message: unknown): Promise<unknown>;
        interface Port {
            name: string;
            postMessage(message: unknown): void;
            onMessage: { addListener(callback: (message: any) => void): void };
            onDisconnect: { addListener(callback: () => void): void };
        }
        function connect(info: { name: string }): Port;
        const onConnect: { addListener(callback: (port: Port) => void): void };
        const onMessage: {
            addListener(callback: (message: any, sender: { tab?: { id?: number; url?: string; windowId?: number } }, respond: (response: unknown) => void) => boolean | void): void;
        };
    }

    namespace commands {
        function getAll(): Promise<Array<{ name?: string; shortcut?: string; description?: string }>>;
    }

    namespace alarms {
        function create(name: string, info: { periodInMinutes: number; delayInMinutes?: number }): Promise<void>;
        const onAlarm: { addListener(callback: (alarm: { name: string }) => void): void };
    }

    namespace notifications {
        function create(id: string, options: { type: 'basic'; iconUrl: string; title: string; message: string; priority?: number; requireInteraction?: boolean; buttons?: { title: string }[] }): Promise<string>;
        function clear(id: string): Promise<boolean>;
        const onClicked: { addListener(callback: (id: string) => void): void };
        const onButtonClicked: { addListener(callback: (id: string, index: number) => void): void };
    }

    namespace contextMenus {
        interface OnClickData {
            menuItemId: string | number;
        }
        function create(properties: { id: string; title: string; contexts: string[] }, callback?: () => void): void;
        function removeAll(callback?: () => void): void;
        const onClicked: { addListener(callback: (info: OnClickData, tab?: tabs.Tab) => void): void };
    }

    namespace action {
        function setBadgeText(details: { text: string | null; tabId?: number }): Promise<void>;
        function setBadgeBackgroundColor(details: { color: string; tabId?: number }): Promise<void>;
        function setTitle(details: { title: string; tabId?: number }): Promise<void>;
        function openPopup(): Promise<void>;
        function setPopup(details: { popup: string; tabId?: number }): Promise<void>;
    }

    namespace sidePanel {
        function open(options: { windowId?: number; tabId?: number }): Promise<void>;
        function setPanelBehavior(behavior: { openPanelOnActionClick: boolean }): Promise<void>;
    }

    namespace windows {
        function getCurrent(): Promise<{ id?: number }>;
    }
}
