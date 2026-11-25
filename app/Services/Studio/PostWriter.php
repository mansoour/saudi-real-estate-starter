<?php

namespace App\Services\Studio;

use App\Branding\Branding;
use App\Localization\LocalizedUrls;
use App\Models\Announcement;
use App\Models\Plan;
use App\Models\Post;
use App\Models\PromoCode;
use App\Models\SocialPost;
use App\Services\Ai\GeminiClient;

/**
 * Writes an idea's Arabic and English post with AI, from the facts the site holds about it
 * (dates, prices and numbers come from the data, never from the AI), and gives the page each
 * post links to.
 */
class PostWriter
{
    private const RULES = <<<'TEXT'
        You write social media posts for SITE, an online service.
        Write one post in Arabic (clear Modern Standard Arabic) and one in English.
        - Use only the facts given. Never add a date, number, price, feature or claim that is not in them.
        - Each post at most 250 characters. End each post with a short call to try SITE, then 2–3 relevant
          hashtags (Arabic hashtags in the Arabic post).
        - Start with what matters to the reader (what it is, why it is useful, any deadline); a friendly,
          confident tone; at most one emoji.
        - Do not include a link: it is added when the post is shared.
        Reply as JSON: {"ar": "...", "en": "..."}.
        TEXT;

    public function __construct(
        private readonly GeminiClient $gemini,
        private readonly LocalizedUrls $urls,
        private readonly Branding $branding,
    ) {}

    public function available(): bool
    {
        return $this->gemini->configured();
    }

    /** Writes the idea's two texts and marks it a draft; false when AI is off or gave no usable answer. */
    public function write(SocialPost $idea): bool
    {
        if (! $this->available()) {
            return false;
        }

        $rules = str_replace('SITE', $this->branding->name('en'), self::RULES);
        $answer = $this->gemini->for('studio_post')->json($rules, (string) json_encode(['kind' => $idea->kind, 'facts' => $this->facts($idea), 'notes' => $idea->notes], JSON_UNESCAPED_UNICODE), 0.6, 60);
        $arabic = trim((string) ($answer['ar'] ?? ''));
        $english = trim((string) ($answer['en'] ?? ''));
        if ($arabic === '' || $english === '' || ! preg_match('/\p{Arabic}/u', $arabic)) {
            return false;
        }

        $idea->update(['text_ar' => $arabic, 'text_en' => $english, 'status' => $idea->status === 'idea' ? 'draft' : $idea->status]);

        return true;
    }

    /**
     * The page a post links to, in that language, tagged so its visits show in Admin → Visits as
     * this Studio post on that platform.
     */
    public function link(SocialPost $idea, string $locale, ?string $platform = null): ?string
    {
        $source = $idea->source;
        $url = match (true) {
            $source instanceof Post => $source->url(),
            $source instanceof Announcement => $source->url ?: $this->urls->for(route('home'), $locale),
            $source instanceof PromoCode, $source instanceof Plan => $this->urls->for(route('pricing'), $locale),
            default => null,
        };
        if ($url === null || $platform === null) {
            return $url;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query(['utm_source' => $platform, 'utm_medium' => 'social', 'utm_campaign' => 'studio-'.$idea->id]);
    }

    /**
     * The platform's own share page, opened with the post (in that language) and its link ready
     * to send; staff check it and press post there. Null without text.
     */
    public function shareUrl(SocialPost $idea, string $locale, string $platform): ?string
    {
        $text = (string) ($locale === 'ar' ? $idea->text_ar : $idea->text_en);
        if ($text === '') {
            return null;
        }
        $link = (string) $this->link($idea, $locale, $platform);

        return match ($platform) {
            'x' => 'https://x.com/intent/post?'.http_build_query(array_filter(['text' => $text, 'url' => $link])),
            'linkedin' => $link !== '' ? 'https://www.linkedin.com/sharing/share-offsite/?'.http_build_query(['url' => $link]) : null,
            'whatsapp' => 'https://wa.me/?'.http_build_query(['text' => trim($text."\n".$link)]),
            'telegram' => 'https://t.me/share/url?'.http_build_query(array_filter(['url' => $link ?: null, 'text' => $text])),
            'facebook' => $link !== '' ? 'https://www.facebook.com/sharer/sharer.php?'.http_build_query(['u' => $link]) : null,
            default => null,
        };
    }

    /**
     * What a picture for the idea starts with in that language: a badge, a headline, a few fact
     * lines, a background photo and a logo (both on this site, so the browser can draw them).
     *
     * Words between *stars* in the headline are highlighted by templates that do so; the number
     * (a discount, a price) is shown big by the number templates.
     *
     * @return array{badge: string, tagline: string, headline: string, number: string, lines: list<string>, slides: list<array{badge: string, headline: string, lines: list<string>}>, photo: ?string, logo: ?string, hashtags: string}
     */
    public function design(SocialPost $idea, string $locale): array
    {
        $source = $idea->source;
        $date = fn ($day) => $day ? $day->locale($locale)->translatedFormat('j F Y') : null;

        [$headline, $lines, $photo] = match (true) {
            $source instanceof Post => [$source->title, [$source->excerpt ?: $source->meta_description], $source->coverUrl()],
            $source instanceof Announcement => [$source->localized('title', $locale), [mb_substr(strip_tags((string) $source->localized('body', $locale)), 0, 160)], null],
            $source instanceof PromoCode => [
                __('studio.design.promo_headline', ['percent' => '*'.$source->discount_percent.'%*'], $locale),
                [
                    __('studio.design.promo_code', ['code' => $source->code], $locale),
                    $source->ends_at ? __('studio.design.ends', ['date' => $date($source->ends_at)], $locale) : null,
                ],
                null,
            ],
            $source instanceof Plan => [
                $source->localized('name', $locale),
                [$source->localized('description', $locale)],
                null,
            ],
            default => [$idea->label, [], null],
        };

        $badge = __('studio.design.badges.'.$idea->kind, [], $locale);
        $clean = fn (array $lines) => array_values(array_filter(array_map(fn ($line) => $line ? mb_substr(trim((string) $line), 0, 160) : null, $lines)));
        $slides = [['badge' => $badge, 'headline' => (string) $headline, 'lines' => $clean($lines)]];

        return [
            'badge' => $badge,
            'tagline' => __('studio.design.tagline', [], $locale),
            'headline' => (string) $headline,
            'number' => $this->number($idea),
            'lines' => $slides[0]['lines'],
            'slides' => $slides,
            'photo' => $photo,
            'logo' => null,
            'hashtags' => implode(' ', $this->hashtags($idea, $locale)),
        ];
    }

    /** The figure a number template shows big: a promotion's discount, or a plan's lowest price. */
    private function number(SocialPost $idea): string
    {
        $source = $idea->source;

        return match (true) {
            $source instanceof PromoCode => $source->discount_percent.'%',
            $source instanceof Plan => ($price = collect($source->offeredPrices())->min()) ? number_format((float) $price).' '.$source->currency : '',
            default => '',
        };
    }

    /**
     * Hashtags for the post: the site's name, then the blog section of an article.
     *
     * @return list<string>
     */
    public function hashtags(SocialPost $idea, string $locale): array
    {
        $source = $idea->source;
        $tag = fn (?string $words) => $words ? '#'.preg_replace('/[^\p{L}\p{N}_]+/u', '', str_replace([' ', '-'], '_', trim($words))) : null;

        return array_values(array_unique(array_filter([
            $tag($this->branding->name($locale)),
            $source instanceof Post ? $tag($source->category?->localized('name', $locale)) : null,
            $source instanceof Post ? $tag($source->focus_keyword) : null,
        ])));
    }

    /** @return array<string, mixed> what the site knows about the idea's subject */
    public function facts(SocialPost $idea): array
    {
        $source = $idea->source;
        $both = fn (callable $value) => ['ar' => $value('ar'), 'en' => $value('en')];

        return array_filter(['site' => $this->branding->name('en'), ...match (true) {
            $source instanceof Post => [
                'article_title' => $source->title,
                'article_language' => $source->locale,
                'summary' => $source->excerpt ?: $source->meta_description,
            ],
            $source instanceof Announcement => [
                'announcement' => $both(fn (string $locale) => $source->localized('title', $locale)),
                'details' => $both(fn (string $locale) => mb_substr(strip_tags((string) $source->localized('body', $locale)), 0, 600)),
            ],
            $source instanceof PromoCode => [
                'promo_code' => $source->code,
                'discount_percent' => $source->discount_percent,
                'ends' => $source->ends_at?->toDateString(),
                'first_payment_only' => $source->first_payment_only,
            ],
            $source instanceof Plan => [
                'plan' => $both(fn (string $locale) => $source->localized('name', $locale)),
                'description' => $both(fn (string $locale) => $source->localized('description', $locale)),
                'prices' => $source->offeredPrices(),
                'currency' => $source->currency,
            ],
            default => ['idea' => $idea->label],
        }], fn ($value) => $value !== null && $value !== '' && $value !== []);
    }
}
