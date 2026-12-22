<?php

namespace App\Support;

use App\Models\Property;
use App\Models\PropertyRequest;
use App\Settings\SettingsService;
use Illuminate\Http\Request;

/**
 * Marketing tags (Settings → Tracking): Google Analytics 4 and the Meta, TikTok and Snap pixels,
 * each on once its id is entered. They load only for visitors who chose "Accept all" in the
 * cookie notice (the cookie_notice cookie set to "all"); nothing is sent before.
 *
 * The site's events are collected here as they happen (a property viewed, a request or listing
 * sent) and written into the page by <x-tracking />, which sends each to every tag in its own
 * words. An event that happens before a redirect (a request sent) waits in the session for the
 * next page.
 */
class Tracking
{
    /** The tags and the setting holding each one's id. */
    public const TAGS = ['ga4' => 'tracking.ga4_id', 'meta' => 'tracking.meta_pixel_id', 'tiktok' => 'tracking.tiktok_pixel_id', 'snap' => 'tracking.snap_pixel_id'];

    /** The cookie notice's answer that allows the tags. */
    public const CONSENT = 'all';

    private const SESSION = 'tracking.events';

    public function __construct(private readonly SettingsService $settings) {}

    /** @return array<string, string> tag => its id, for the tags set up */
    public function ids(): array
    {
        return array_filter(array_map(fn (string $key) => trim((string) $this->settings->get($key)), self::TAGS));
    }

    /** At least one tag is set up: the cookie notice asks before any loads. */
    public function active(): bool
    {
        return $this->ids() !== [];
    }

    public function consented(Request $request): bool
    {
        return $request->cookie('cookie_notice') === self::CONSENT;
    }

    /** A property page seen. */
    public function viewProperty(Property $property): void
    {
        $this->push('view_item', $this->item((string) $property->reference(), (string) $property->localized('title'), (float) $property->price));
    }

    /** A request or an owner's listing sent (shown on the page that follows): a lead for the office. */
    public function lead(PropertyRequest $request): void
    {
        $this->later('generate_lead', $this->item($request->reference(), $request->kindLabel(), (float) ($request->payment_amount ?? 0)));
    }

    /**
     * The events for this page: those that waited for it and those of this request.
     *
     * @return list<array{name: string, data: array<string, mixed>}>
     */
    public function events(Request $request): array
    {
        $waiting = $request->hasSession() ? (array) $request->session()->pull(self::SESSION, []) : [];

        return [...$waiting, ...(array) $request->attributes->get(self::SESSION, [])];
    }

    /** @param  array<string, mixed>  $data */
    private function push(string $name, array $data): void
    {
        // Kept on the request itself, so nothing carries over to another request (long-running servers, tests).
        if ($this->active()) {
            $request = request();
            $request->attributes->set(self::SESSION, [...(array) $request->attributes->get(self::SESSION, []), ['name' => $name, 'data' => $data]]);
        }
    }

    /** @param  array<string, mixed>  $data */
    private function later(string $name, array $data): void
    {
        $request = request();
        if ($this->active() && $request->hasSession()) {
            $request->session()->put(self::SESSION, [...(array) $request->session()->get(self::SESSION, []), ['name' => $name, 'data' => $data]]);
        }
    }

    /** @return array{currency: string, value: float, items: list<array{id: string, name: string, price: float, quantity: int}>} */
    private function item(string $id, string $name, float $value): array
    {
        return [
            'currency' => (string) config('saas.currency', 'SAR'),
            'value' => round($value, 2),
            'items' => [['id' => $id, 'name' => $name, 'price' => round($value, 2), 'quantity' => 1]],
        ];
    }
}
