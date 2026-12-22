<?php

namespace App\Branding;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Footer
{
    public const ICONS = ['globe', 'instagram', 'x', 'tiktok', 'snapchat', 'youtube', 'whatsapp', 'facebook', 'linkedin', 'threads', 'telegram', 'twitter', 'music-2', 'send', 'github'];

    /** Icons drawn with the networks' own marks (Simple Icons); the others come from Lucide. */
    public const BRAND_ICONS = ['instagram', 'x', 'tiktok', 'snapchat', 'youtube', 'whatsapp', 'facebook', 'threads', 'telegram'];

    /** The office's own accounts (@Teezaar), shown until staff change them in Branding, Footer. */
    public const DEFAULT_SOCIALS = [
        ['label' => 'Instagram', 'url' => 'https://www.instagram.com/teezaar', 'icon' => 'instagram'],
        ['label' => 'X', 'url' => 'https://x.com/Teezaar', 'icon' => 'x'],
        ['label' => 'TikTok', 'url' => 'https://www.tiktok.com/@teezaar', 'icon' => 'tiktok'],
        ['label' => 'YouTube', 'url' => 'https://www.youtube.com/@Teezaar', 'icon' => 'youtube'],
        ['label' => 'WhatsApp', 'url' => 'https://wa.me/966509492070', 'icon' => 'whatsapp'],
    ];

    public const STORES = ['chrome' => 'chrome', 'apple' => 'apple', 'android' => 'smartphone'];

    /** Pages the verification badge can show on (chosen in Branding → Footer). */
    public const SEAL_PAGES = ['home', 'about', 'legal', 'help', 'contact', 'reviews', 'newsletter', 'blog', 'account', 'start'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array<string, mixed> */
    public function defaults(): array
    {
        // Empty until staff fill them in (Admin -> Branding -> Footer): registration details,
        // the business seal and logos are set per site; the social accounts start as the office's own.
        return [
            'show_logo' => true, 'show_tagline' => false, 'show_payment_provider' => true,
            'description' => ['ar' => __('ui.footer.description', [], 'ar'), 'en' => __('ui.footer.description', [], 'en')],
            'legal_text' => ['en' => '', 'ar' => ''],
            'contact_text' => ['en' => (string) config('saas.support_email'), 'ar' => (string) config('saas.support_email')],
            'legal_url' => null,
            'socials' => self::DEFAULT_SOCIALS,
            'assets' => [],
            'seal_enabled' => false, 'seal_token' => '',
            'seal_pages' => ['home', 'about', 'legal', 'help', 'contact', 'reviews', 'newsletter'], 'seal_mobile' => true, 'seal_desktop' => true,
            'stores' => array_map(fn (): array => ['enabled' => false, 'url' => ''], array_combine(array_keys(self::STORES), array_keys(self::STORES))),
        ];
    }

    /** The icon component for a social link's icon. */
    public static function iconComponent(string $icon): string
    {
        return (in_array($icon, self::BRAND_ICONS, true) ? 'si-' : 'lucide-').$icon;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        $stored = Cache::rememberForever('saas.footer.v1', function (): array {
            $json = DB::table('settings')->where('key', 'footer')->value('value');

            return $json ? (json_decode($json, true) ?: []) : [];
        });

        return array_replace($this->defaults(), $stored);
    }

    /** @param array<string, string> $texts */
    public function localized(array $texts): string
    {
        return $texts[app()->getLocale()] ?? $texts[config('app.fallback_locale', 'en')] ?? '';
    }

    public static function validLink(string $value): bool
    {
        return preg_match('#^/(?![/\\\\])[^\s<>"\'\\\\]*$#D', $value) === 1
            || (str_starts_with($value, 'https://') && filter_var($value, FILTER_VALIDATE_URL) !== false && ! preg_match('/[\s<>"\']/', $value));
    }

    /**
     * Which group of pages a route belongs to, for the badge. The app's start page counts
     * only for visitors; members never see the badge inside the app.
     */
    public static function sealPageFor(?string $route, bool $signedIn): ?string
    {
        return match (true) {
            $route === null => null,
            $route === 'home' => 'home',
            $route === 'about' => 'about',
            in_array($route, ['privacy', 'terms', 'refunds', 'cookies'], true) => 'legal',
            $route === 'help' => 'help',
            str_starts_with($route, 'contact') => 'contact',
            str_starts_with($route, 'reviews') => 'reviews',
            str_starts_with($route, 'newsletter') => 'newsletter',
            str_starts_with($route, 'blog') => 'blog',
            str_starts_with($route, 'member-profile') => 'account',
            $route === 'dashboard' => $signedIn ? null : 'start',
            in_array($route, ['profile.edit', 'account.security', 'account.privacy', 'notifications.settings'], true) => 'account',
            default => null,
        };
    }

    /**
     * Where the badge sits on a phone: floating where people pay (the shop's checkout), in the
     * footer on the site's other pages so it does not cover what is being read, and
     * nowhere without a footer to hold it (the app) or when phones are switched off in Branding → Footer.
     *
     * @return 'float'|'footer'|'off'
     */
    public function sealOnPhone(?string $route, bool $hasFooter): string
    {
        return match (true) {
            ! $this->all()['seal_mobile'] => 'off',
            str_starts_with((string) $route, 'store.checkout') => 'float',
            $hasFooter => 'footer',
            default => 'off',
        };
    }

    /** The badge on this request's page: switched on, with a token, and the page chosen. */
    public function sealShownOn(?string $route, bool $signedIn): bool
    {
        $settings = $this->all();
        $page = self::sealPageFor($route, $signedIn);

        return $settings['seal_enabled'] && filled($settings['seal_token']) && $page !== null && in_array($page, (array) $settings['seal_pages'], true);
    }

    public function assetUrl(string $file): string
    {
        return route('media.footer', $file);
    }

    /** @param array<string, mixed> $values */
    public function save(array $values, User $actor): void
    {
        $current = $this->all();
        $previous = collect($current['assets'])->keyBy('id');
        $assets = [];
        foreach ($values['assets'] ?? [] as $item) {
            $old = $previous->get($item['id'] ?? '') ?? [];
            $file = $old['file'] ?? null;
            if ($upload = $item['upload'] ?? null) {
                $extension = $upload->guessExtension() === 'jpeg' ? 'jpg' : $upload->guessExtension();
                $file = Str::lower(Str::random(24)).'.'.$extension;
                Storage::disk('media')->put('branding/footer/'.$file, $upload->getContent());
            }
            if ($file) {
                $assets[] = ['id' => $old['id'] ?? Str::lower(Str::random(16)), 'file' => $file,
                    'kind' => $item['kind'], 'label' => $item['label'], 'url' => $item['url'] ?? '', 'enabled' => (bool) $item['enabled']];
            }
        }
        $values['assets'] = $assets;
        $values['socials'] = array_values($values['socials'] ?? []);
        foreach (['show_logo', 'show_tagline', 'seal_enabled'] as $flag) {
            $values[$flag] = (bool) $values[$flag];
        }
        $values['show_payment_provider'] = (bool) ($values['show_payment_provider'] ?? $current['show_payment_provider'] ?? true);
        $values['seal_pages'] = array_values(array_intersect(self::SEAL_PAGES, (array) ($values['seal_pages'] ?? [])));
        $values['seal_mobile'] = (bool) ($values['seal_mobile'] ?? true);
        $values['seal_desktop'] = (bool) ($values['seal_desktop'] ?? true);
        foreach ($values['stores'] as &$store) {
            $store['enabled'] = (bool) $store['enabled'];
        }
        unset($store);
        DB::table('settings')->updateOrInsert(['key' => 'footer'], [
            'value' => json_encode($values, JSON_UNESCAPED_UNICODE), 'updated_by' => $actor->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Cache::forget('saas.footer.v1');
        $kept = array_column($assets, 'file');
        foreach ($current['assets'] as $old) {
            if (! in_array($old['file'], $kept, true)) {
                Storage::disk('media')->delete('branding/footer/'.$old['file']);
            }
        }
        $this->audit->record('footer.updated', metadata: ['assets' => count($assets), 'socials' => count($values['socials'])], actor: $actor);
    }
}
