import { afterEach, describe, expect, it } from 'vitest';
import { startFooterSeal } from '../../js/footer-seal';

const origin = 'https://eauthenticate.saudibusiness.gov.sa';
let stop: (() => void) | undefined;

afterEach(() => {
    stop?.();
    stop = undefined;
    document.body.innerHTML = '';
});

function fixture(): HTMLIFrameElement {
    document.body.innerHTML = `<div data-test="footer-sbc-seal" data-token="fixture-token"></div><iframe class="sbc-seal-frame" src="${origin}/EAuthSealApi/seal?token=fixture-token"></iframe>`;
    return document.querySelector('iframe')!;
}

function send(frame: HTMLIFrameElement, height: number, senderOrigin = origin, source = frame.contentWindow): void {
    window.dispatchEvent(new MessageEvent('message', { origin: senderOrigin, source, data: { sbcSeal: true, height } }));
}

describe('Official footer seal theme', () => {
    it('themes the badge and restores the official colors while the popup is expanded', () => {
        const frame = fixture();
        stop = startFooterSeal();
        expect(frame.dataset.sealState).toBe('collapsed');

        send(frame, 560);
        expect(frame.dataset.sealState).toBe('expanded');

        send(frame, 44);
        expect(frame.dataset.sealState).toBe('collapsed');
    });

    it('ignores messages from a different origin or window', () => {
        const frame = fixture();
        stop = startFooterSeal();

        send(frame, 560, 'https://example.com');
        send(frame, 560, origin, window);

        expect(frame.dataset.sealState).toBe('collapsed');
    });

    it('finds the iframe when the async official script adds it later', async () => {
        document.body.innerHTML = '<div data-test="footer-sbc-seal" data-token="fixture-token"></div>';
        stop = startFooterSeal();
        const frame = document.createElement('iframe');
        frame.className = 'sbc-seal-frame';
        frame.src = `${origin}/EAuthSealApi/seal?token=fixture-token`;

        document.body.append(frame);
        await Promise.resolve();

        expect(frame.dataset.sealState).toBe('collapsed');
    });
});
