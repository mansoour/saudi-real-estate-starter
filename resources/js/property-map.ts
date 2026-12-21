/**
 * Google Maps for properties: the public map of a list (a pin per property, a small card when
 * one is chosen) and the pin picker on a property's form in administration. The Maps
 * JavaScript API is loaded once, only on pages that show a map and only when staff saved a key
 * (Admin > Integrations > Maps); the language follows the page.
 */

interface Pin {
    id: number;
    lat: number;
    lng: number;
    title: string;
    price: string;
    location: string;
    url: string;
    image: string | null;
}

interface LatLng {
    lat: number;
    lng: number;
}

/* eslint-disable @typescript-eslint/no-explicit-any */
type Maps = any;

let loading: Promise<Maps> | null = null;

function loadMaps(key: string): Promise<Maps> {
    const win = window as any;
    if (win.google?.maps?.Map) {
        return Promise.resolve(win.google.maps);
    }
    loading ??= new Promise((resolve, reject) => {
        win.__propertyMapsReady = () => resolve(win.google.maps);
        const script = document.createElement('script');
        const language = document.documentElement.lang || 'en';
        script.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(key)}&language=${encodeURIComponent(language)}&region=SA&loading=async&callback=__propertyMapsReady`;
        script.async = true;
        script.onerror = () => reject(new Error('maps'));
        document.head.appendChild(script);
    });

    return loading;
}

/** A property's small card in the map's pop-up, built from text (never HTML from data). */
function card(pin: Pin, openLabel: string): HTMLElement {
    const box = document.createElement('a');
    box.href = pin.url;
    box.className = 'block w-56 text-start text-gray-900 no-underline';
    if (pin.image) {
        const img = document.createElement('img');
        img.src = pin.image;
        img.alt = '';
        img.className = 'mb-2 h-28 w-full rounded-md object-cover';
        box.appendChild(img);
    }
    const lines: Array<[string, string]> = [
        [pin.price, 'block font-semibold text-brand-800'],
        [pin.title, 'block text-sm font-medium'],
        [pin.location, 'block text-xs text-gray-600'],
        [openLabel, 'mt-1 block text-xs font-semibold text-brand-700 underline'],
    ];
    for (const [text, className] of lines) {
        const span = document.createElement('span');
        span.textContent = text;
        span.className = className;
        box.appendChild(span);
    }

    return box;
}

export function propertyMap(options: { key: string; pins: Pin[]; center: LatLng; openLabel: string }) {
    return {
        failed: false,
        async init(this: { $refs: Record<string, HTMLElement>; failed: boolean }) {
            if (!options.key) {
                return;
            }
            try {
                const maps = await loadMaps(options.key);
                const map = new maps.Map(this.$refs.canvas, { center: options.center, zoom: 11, mapTypeControl: false, streetViewControl: false, clickableIcons: false });
                const info = new maps.InfoWindow();
                const bounds = new maps.LatLngBounds();
                for (const pin of options.pins) {
                    const marker = new maps.Marker({ position: { lat: pin.lat, lng: pin.lng }, map, title: `${pin.title} · ${pin.price}` });
                    marker.addListener('click', () => {
                        info.setContent(card(pin, options.openLabel));
                        info.open({ map, anchor: marker });
                    });
                    bounds.extend(marker.getPosition());
                }
                if (options.pins.length > 1) {
                    map.fitBounds(bounds, 48);
                } else if (options.pins.length === 1) {
                    map.setCenter({ lat: options.pins[0].lat, lng: options.pins[0].lng });
                    map.setZoom(15);
                }
            } catch {
                this.failed = true;
            }
        },
    };
}

/** One property's place on its page: a single pin. */
export function propertyLocation(options: { key: string; lat: number; lng: number }) {
    return {
        failed: false,
        async init(this: { $refs: Record<string, HTMLElement>; failed: boolean }) {
            if (!options.key) {
                return;
            }
            try {
                const maps = await loadMaps(options.key);
                const position = { lat: options.lat, lng: options.lng };
                const map = new maps.Map(this.$refs.canvas, { center: position, zoom: 15, mapTypeControl: false, streetViewControl: false });
                new maps.Marker({ position, map });
            } catch {
                this.failed = true;
            }
        },
    };
}

/** The pin picker on a property's form: a click or a drag sets the two coordinate fields. */
export function locationPicker(options: { key: string; lat: string; lng: string; center: LatLng }) {
    return {
        lat: options.lat,
        lng: options.lng,
        failed: false,
        async init(this: { $refs: Record<string, HTMLElement>; $watch: (key: string, fn: () => void) => void; lat: string; lng: string; failed: boolean }) {
            // Without a key the coordinates are typed in; there is no map.
            if (!options.key) {
                return;
            }
            try {
                const maps = await loadMaps(options.key);
                const start = this.lat && this.lng ? { lat: Number(this.lat), lng: Number(this.lng) } : options.center;
                const map = new maps.Map(this.$refs.canvas, { center: start, zoom: this.lat ? 15 : 11, mapTypeControl: false, streetViewControl: false, clickableIcons: false });
                const marker = new maps.Marker({ position: start, map, draggable: true, visible: Boolean(this.lat && this.lng) });
                const place = (position: Maps) => {
                    this.lat = position.lat().toFixed(7);
                    this.lng = position.lng().toFixed(7);
                    marker.setPosition(position);
                    marker.setVisible(true);
                };
                map.addListener('click', (event: Maps) => place(event.latLng));
                marker.addListener('dragend', () => place(marker.getPosition()));
                // Typed coordinates move the pin.
                const typed = () => {
                    const lat = Number(this.lat);
                    const lng = Number(this.lng);
                    if (this.lat !== '' && this.lng !== '' && Number.isFinite(lat) && Number.isFinite(lng)) {
                        marker.setPosition({ lat, lng });
                        marker.setVisible(true);
                        map.panTo({ lat, lng });
                    }
                };
                this.$watch('lat', typed);
                this.$watch('lng', typed);
            } catch {
                this.failed = true;
            }
        },
    };
}
