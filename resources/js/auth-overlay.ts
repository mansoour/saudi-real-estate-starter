/**
 * The sign-in overlay (resources/views/components/auth-overlay.blade.php): an email or phone gets a
 * code, the code signs in (or opens the last step for someone new: first and last name and the other
 * address). Links marked [data-auth-open] open it instead of going to the sign-in page.
 */
interface OverlayConfig {
    routes: { send: string; verify: string; details: string };
    phoneAvailable: boolean;
    resendIn: string;
    error: string;
}

type Step = 'contact' | 'code' | 'details';

/** Alpine's helpers on the component (added by Alpine at run time). */
interface AlpineMagics {
    $nextTick: (callback: () => void) => void;
    $root: HTMLElement;
}

async function post(url: string, body: Record<string, unknown>): Promise<{ ok: boolean; data: Record<string, unknown>; message: string | null }> {
    const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify(body),
    });
    const json = await response.json().catch(() => ({}));
    const errors = (json.errors ?? {}) as Record<string, string[]>;
    const first = Object.values(errors)[0]?.[0] ?? (typeof json.message === 'string' && ! response.ok ? json.message : null);

    return { ok: response.ok, data: (json.data ?? {}) as Record<string, unknown>, message: first };
}

export function authOverlay(config: OverlayConfig) {
    return {
        ...({} as AlpineMagics),
        open: false,
        step: 'contact' as Step,
        channel: config.phoneAvailable ? 'phone' : 'email',
        phoneAvailable: config.phoneAvailable,
        dial: '+966',
        number: '',
        email: '',
        code: '',
        sentTo: '',
        resendLeft: 0,
        timer: 0 as number,
        ask: 'phone' as 'phone' | 'email',
        firstName: '',
        lastName: '',
        otherEmail: '',
        otherDial: '+966',
        otherNumber: '',
        marketing: false,
        busy: false,
        error: '' as string,

        init(): void {
            document.addEventListener('click', (event) => {
                const link = (event.target as HTMLElement).closest('[data-auth-open]');
                if (link && ! event.defaultPrevented && ! (event as MouseEvent).metaKey && ! (event as MouseEvent).ctrlKey) {
                    event.preventDefault();
                    this.show();
                }
            });
        },
        show(): void {
            this.open = true;
            this.error = '';
            document.documentElement.classList.add('overflow-hidden');
            this.$nextTick(() => this.$root.querySelector<HTMLInputElement>('[data-autofocus]:not([hidden]) input, input[data-autofocus]')?.focus());
        },
        close(): void {
            this.open = false;
            document.documentElement.classList.remove('overflow-hidden');
        },
        useChannel(channel: 'phone' | 'email'): void {
            this.channel = channel;
            this.error = '';
        },
        /** A typed number as one address: as given with a +, else after the chosen country code. */
        phoneOf(dial: string, number: string): string {
            const typed = number.replace(/[^\d+]/g, '');

            return typed.startsWith('+') ? typed : dial + typed.replace(/^0+/, '');
        },
        destination(): string {
            return this.channel === 'phone' ? this.phoneOf(this.dial, this.number) : this.email.trim();
        },
        resendLabel(): string {
            return config.resendIn.replace(':seconds', String(this.resendLeft));
        },
        countdown(seconds: number): void {
            this.resendLeft = seconds;
            window.clearInterval(this.timer);
            this.timer = window.setInterval(() => {
                this.resendLeft = Math.max(0, this.resendLeft - 1);
                if (this.resendLeft === 0) window.clearInterval(this.timer);
            }, 1000);
        },
        async run(task: () => Promise<void>): Promise<void> {
            if (this.busy) return;
            this.busy = true;
            this.error = '';
            try {
                await task();
            } catch {
                this.error = config.error;
            } finally {
                this.busy = false;
            }
        },
        sendCode(): Promise<void> {
            return this.run(async () => {
                const result = await post(config.routes.send, { channel: this.channel, destination: this.destination() });
                if (! result.ok) {
                    this.error = result.message ?? config.error;

                    return;
                }
                this.sentTo = String(result.data.sent_to ?? this.destination());
                this.code = '';
                this.step = 'code';
                this.countdown(Number(result.data.resend_in ?? 60));
                this.$nextTick(() => this.$root.querySelector<HTMLInputElement>('#auth-code')?.focus());
            });
        },
        verifyCode(): Promise<void> {
            return this.run(async () => {
                const result = await post(config.routes.verify, { code: this.code });
                if (! result.ok) {
                    this.error = result.message ?? config.error;

                    return;
                }
                if (result.data.redirect) {
                    window.location.assign(String(result.data.redirect));

                    return;
                }
                this.ask = result.data.ask === 'email' ? 'email' : 'phone';
                this.step = 'details';
                this.$nextTick(() => this.$root.querySelector<HTMLInputElement>('#auth-first')?.focus());
            });
        },
        saveDetails(): Promise<void> {
            return this.run(async () => {
                const result = await post(config.routes.details, {
                    first_name: this.firstName,
                    last_name: this.lastName,
                    email: this.ask === 'email' ? this.otherEmail.trim() : null,
                    phone: this.ask === 'phone' ? this.phoneOf(this.otherDial, this.otherNumber) : null,
                    marketing: this.marketing,
                });
                if (! result.ok) {
                    this.error = result.message ?? config.error;

                    return;
                }
                window.location.assign(String(result.data.redirect ?? '/app'));
            });
        },
    };
}
