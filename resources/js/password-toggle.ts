/**
 * An eye button inside every password field of the website (sign in, sign up, reset,
 * account and administration), to show what was typed. The labels come from the page
 * (<meta name="saas-password-labels">) so they follow the site language.
 */
const EYE = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>';
const EYE_OFF = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49"/><path d="M14.084 14.158a3 3 0 0 1-4.242-4.242"/><path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143"/><path d="m2 2 20 20"/></svg>';

function labels(): { show: string; hide: string } {
    try {
        return JSON.parse(document.querySelector<HTMLMetaElement>('meta[name="saas-password-labels"]')?.content ?? '');
    } catch {
        return { show: 'Show password', hide: 'Hide password' };
    }
}

export function enhancePasswordFields(root: ParentNode = document): void {
    const text = labels();

    root.querySelectorAll<HTMLInputElement>('input[type="password"]:not([data-password-toggle])').forEach((input) => {
        input.dataset.passwordToggle = '1';

        const wrap = document.createElement('span');
        wrap.className = 'relative block';
        input.parentNode?.insertBefore(wrap, input);
        wrap.appendChild(input);
        input.style.paddingInlineEnd = '2.75rem';

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'absolute inset-y-0 end-0 flex w-10 items-center justify-center text-gray-400 hover:text-gray-700 focus:outline-none focus-visible:text-brand-700';
        const render = () => {
            const shown = input.type === 'text';
            button.innerHTML = shown ? EYE_OFF : EYE;
            button.setAttribute('aria-label', shown ? text.hide : text.show);
            button.setAttribute('aria-pressed', String(shown));
            button.title = shown ? text.hide : text.show;
        };
        button.addEventListener('click', () => {
            input.type = input.type === 'password' ? 'text' : 'password';
            render();
            input.focus();
        });
        // Never left visible after sending the form.
        input.form?.addEventListener('submit', () => {
            input.type = 'password';
            render();
        });
        render();
        wrap.appendChild(button);
    });
}
