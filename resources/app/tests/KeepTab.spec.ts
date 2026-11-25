import { afterEach, describe, expect, it } from 'vitest';
import { keepTabOnSubmit } from '../../js/keep-tab';

let stop: (() => void) | undefined;

afterEach(() => {
    stop?.();
    stop = undefined;
    document.body.innerHTML = '';
    history.replaceState(null, '', '/');
});

function submit(form: HTMLFormElement, submitter: HTMLElement | null = null): void {
    form.dispatchEvent(new SubmitEvent('submit', { bubbles: true, cancelable: true, submitter }));
}

describe('Keeping the open tab when a form is saved', () => {
    it('sends the open tab with a form inside the tabs, replacing an older one', () => {
        document.body.innerHTML = '<div data-keep-tab><form action="/admin/settings#settings-general"><button>Save</button></form></div>';
        stop = keepTabOnSubmit();
        history.replaceState(null, '', '/admin/settings#settings-engagement');

        const form = document.querySelector('form')!;
        submit(form);

        expect(form.getAttribute('action')).toBe('/admin/settings#settings-engagement');
    });

    it('sends it with the button that posts somewhere else', () => {
        document.body.innerHTML = '<div data-keep-tab><form action="/admin/integrations"><button formaction="/admin/integrations/test">Test</button></form></div>';
        stop = keepTabOnSubmit();
        history.replaceState(null, '', '/admin/integrations#integrations-mail');

        const button = document.querySelector('button')!;
        submit(document.querySelector('form')!, button);

        expect(button.getAttribute('formaction')).toBe('/admin/integrations/test#integrations-mail');
        expect(document.querySelector('form')!.getAttribute('action')).toBe('/admin/integrations');
    });

    it('leaves forms alone outside tabs or with no tab open', () => {
        document.body.innerHTML = '<form id="outside" action="/logout"></form><div data-keep-tab><form id="inside" action="/admin/branding"></form></div>';
        stop = keepTabOnSubmit();
        history.replaceState(null, '', '/admin/branding#branding-footer');
        submit(document.querySelector<HTMLFormElement>('#outside')!);
        expect(document.querySelector('#outside')!.getAttribute('action')).toBe('/logout');

        history.replaceState(null, '', '/admin/branding');
        submit(document.querySelector<HTMLFormElement>('#inside')!);
        expect(document.querySelector('#inside')!.getAttribute('action')).toBe('/admin/branding');
    });
});
