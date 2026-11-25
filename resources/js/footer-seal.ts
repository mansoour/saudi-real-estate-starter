const sealOrigin = 'https://eauthenticate.saudibusiness.gov.sa';

/** Theme only the collapsed official iframe; its expanded verification card stays unchanged. */
export function startFooterSeal(): () => void {
    const container = document.querySelector<HTMLElement>('[data-test="footer-sbc-seal"]');
    const token = container?.dataset.token;
    if (!token) {
        return () => undefined;
    }

    const frames = new Set<HTMLIFrameElement>();
    function findFrames(): void {
        document.querySelectorAll<HTMLIFrameElement>('iframe.sbc-seal-frame').forEach((frame) => {
            const url = new URL(frame.src, document.baseURI);
            if (url.origin !== sealOrigin || url.pathname !== '/EAuthSealApi/seal' || url.searchParams.get('token') !== token || frames.has(frame)) {
                return;
            }
            frames.add(frame);
            frame.dataset.sealState = 'collapsed';
            // Some phone browsers never load a lazy iframe pinned to the viewport; one in the footer loads as it comes near.
            if (frame.loading === 'lazy' && frame.parentElement === document.body) {
                frame.loading = 'eager';
                frame.src = url.href;
            }
        });
    }

    function onMessage(event: MessageEvent): void {
        if (event.origin !== sealOrigin || event.data?.sbcSeal !== true) {
            return;
        }
        findFrames();
        const height = event.data.height;
        if (typeof height !== 'number' || !Number.isFinite(height) || height <= 0) {
            return;
        }
        frames.forEach((frame) => {
            if (frame.contentWindow === event.source) {
                frame.dataset.sealState = height < 100 ? 'collapsed' : 'expanded';
            }
        });
        document.body.toggleAttribute('data-seal-open', [...frames].some((frame) => frame.dataset.sealState === 'expanded'));
    }

    const observer = new MutationObserver(findFrames);
    observer.observe(document.body, { childList: true, subtree: true });
    window.addEventListener('message', onMessage);
    findFrames();

    return () => {
        observer.disconnect();
        window.removeEventListener('message', onMessage);
        frames.forEach((frame) => delete frame.dataset.sealState);
    };
}
