/**
 * Saving a form on a page with tabs comes back to the same tab. The open tab is in the address
 * (#settings-engagement, #branding-footer…); a form inside [data-keep-tab] sends that address part
 * along, and the browser keeps it through the redirect back to the page.
 */
export function keepTabOnSubmit(root: Document = document): () => void {
    const keep = (event: Event): void => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.closest('[data-keep-tab]') || location.hash.length < 2) {
            return;
        }

        const submitter = (event as SubmitEvent).submitter;
        const target = submitter?.hasAttribute('formaction') ? submitter : form;
        const attribute = target === form ? 'action' : 'formaction';
        const action = target.getAttribute(attribute) ?? location.href;
        target.setAttribute(attribute, action.split('#')[0] + location.hash);
    };

    root.addEventListener('submit', keep);
    return () => root.removeEventListener('submit', keep);
}
