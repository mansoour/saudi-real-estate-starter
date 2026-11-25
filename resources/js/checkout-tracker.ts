import { csrfToken } from './presence';

/**
 * Notes each change made on the checkout page for Admin → Billing → Abandoned checkouts: the period,
 * how to pay, the bank, the terms box, a promo code and the buttons pressed. Of the phone, only
 * whether it looks like a Saudi mobile, never the number (it is kept once it is sent). Sent in the
 * background, so leaving the page or paying is never held up. Pages with [data-checkout-attempt].
 */
export function startCheckoutTracker(): void {
    const root = document.querySelector<HTMLElement>('[data-checkout-attempt]');
    const token = root?.dataset.checkoutAttempt;
    const url = root?.dataset.checkoutActivity;
    if (!root || !token || !url) {
        return;
    }

    const send = (type: string, value: string): void => {
        const body = new FormData();
        body.append('_token', csrfToken());
        body.append('attempt', token);
        body.append('type', type);
        body.append('value', value);
        if (!navigator.sendBeacon?.(url, body)) {
            void fetch(url, { method: 'POST', body, credentials: 'same-origin', keepalive: true }).catch(() => undefined);
        }
    };

    const phone = (value: string): string => {
        const digits = value.replace(/\D/g, '');
        if (digits === '') {
            return 'cleared';
        }

        return /^(?:966|0)?5\d{8}$/.test(digits) ? 'valid' : 'invalid';
    };

    root.addEventListener('change', (event) => {
        const field = event.target;
        if (!(field instanceof HTMLInputElement)) {
            return;
        }
        if (['period', 'method', 'account'].includes(field.name) && field.checked) {
            send(field.name, field.value);
            // A new way to pay picks its first bank or wallet by itself: noted too, once the page has picked it.
            if (field.name === 'method') {
                window.setTimeout(() => {
                    const account = root.querySelector<HTMLInputElement>('input[name="account"]:checked:not(:disabled)');
                    if (account) {
                        send('account', account.value);
                    }
                }, 50);
            }
        } else if (field.name === 'accept') {
            send('accept', field.checked ? 'on' : 'off');
        } else if (field.name === 'mobile') {
            send('mobile', phone(field.value));
        }
    });

    // Pay, or go on to sign up or sign in (the buttons may sit outside the form).
    root.addEventListener('click', (event) => {
        const button = (event.target as Element | null)?.closest?.('button[type="submit"]');
        if (button instanceof HTMLButtonElement && (button.form?.id === 'checkout-form' || button.getAttribute('form') === 'checkout-form')) {
            send('submit', button.value === 'register' || button.value === 'login' ? button.value : 'pay');
        }
    });

    root.querySelector<HTMLFormElement>('[data-test="promo-form"]')?.addEventListener('submit', (event) => {
        const code = (event.currentTarget as HTMLFormElement).querySelector<HTMLInputElement>('[name="promo"]')?.value.trim();
        if (code) {
            send('promo', code);
        }
    });
}
