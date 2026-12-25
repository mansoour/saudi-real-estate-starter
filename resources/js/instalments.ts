/**
 * Tabby's and Tamara's own messages ("4 payments of ..."), beside paid request forms and on the
 * payment page (resources/views/components/instalments.blade.php). Each provider's script loads
 * only when its message comes near the screen.
 */
interface TabbyOptions {
    selector: string;
    currency: string;
    price: string;
    lang: string;
    source?: string;
    publicKey: string;
    merchantCode: string;
}

declare global {
    interface Window {
        TabbyPromo?: new (options: TabbyOptions) => unknown;
        TabbyCard?: new (options: TabbyOptions) => unknown;
        tamaraWidgetConfig?: { lang: string; country: string; publicKey: string };
        TamaraWidgetV2?: { refresh: () => void };
    }
}

function load(src: string): Promise<void> {
    return new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = src;
        script.async = true;
        script.onload = () => resolve();
        script.onerror = () => reject(new Error(src));
        document.head.append(script);
    });
}

async function drawTabby(host: HTMLElement): Promise<void> {
    const { currency = '', price = '', lang = '', place = '', publicKey = '', merchantCode = '', src = '' } = host.dataset;
    await load(src);
    const options: TabbyOptions = { selector: '#' + host.id, currency, price, lang, publicKey, merchantCode };
    if (place === 'payment') {
        if (window.TabbyCard) {
            new window.TabbyCard(options);
        }
    } else if (window.TabbyPromo) {
        new window.TabbyPromo({ ...options, source: 'product' });
    }
}

async function drawTamara(host: HTMLElement): Promise<void> {
    const { country = '', price = '', lang = '', place = '', publicKey = '', src = '' } = host.dataset;
    window.tamaraWidgetConfig = { lang, country, publicKey };
    const widget = document.createElement('tamara-widget');
    widget.setAttribute('type', 'tamara-summary');
    // Tamara's own numbers: 2 is its product message, 6 its checkout one.
    widget.setAttribute('inline-type', place === 'payment' ? '6' : '2');
    widget.setAttribute('amount', price);
    host.replaceChildren(widget);
    await load(src);
    window.TamaraWidgetV2?.refresh();
}

export function startInstalments(): void {
    const hosts = document.querySelectorAll<HTMLElement>('[data-instalments]');
    if (hosts.length === 0) {
        return;
    }
    const near = new IntersectionObserver((entries) => {
        for (const entry of entries) {
            if (entry.isIntersecting) {
                near.unobserve(entry.target);
                const host = entry.target as HTMLElement;
                // A provider's script that does not load leaves the page as it was, without its message.
                void (host.dataset.instalments === 'tabby' ? drawTabby : drawTamara)(host).catch(() => host.replaceChildren());
            }
        }
    }, { rootMargin: '200px' });
    hosts.forEach((host) => near.observe(host));
}
