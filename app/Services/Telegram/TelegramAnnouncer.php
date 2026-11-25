<?php

namespace App\Services\Telegram;

use App\Localization\LocalizedUrls;
use App\Models\Announcement;
use App\Models\Post;
use App\Models\PromoCode;
use App\Models\TelegramChat;
use App\Models\TelegramPost;
use App\Services\Chats\ChatChannels;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

/**
 * Posts the site's news to the channels and groups that asked for it: one post per chat, in the
 * chat's language, sent at once, or kept for staff when the chat wants each post approved.
 * The same news is never posted twice in a chat, and a chat approved after the news happened
 * does not get it.
 */
class TelegramAnnouncer
{
    public function __construct(private readonly TelegramTemplates $templates, private readonly LocalizedUrls $urls, private readonly TelegramPostQueue $queue) {}

    /**
     * @param  string  $occasion  tells apart news about the same subject (e.g. a promotion's start)
     * @return int posts made
     */
    public function announce(string $event, Model $subject, string $occasion = '', ?CarbonInterface $happenedAt = null): int
    {
        $happenedAt ??= now();
        $made = 0;
        if (! app(ChatChannels::class)->on('telegram', 'posts')) {
            return 0;
        }

        $chats = TelegramChat::query()->deliverable()->with('bot')->get()
            ->filter(fn (TelegramChat $chat) => $chat->wants($event) && ($chat->approved_at === null || $chat->approved_at->lessThanOrEqualTo($happenedAt)));

        foreach ($chats as $chat) {
            $post = $this->draft($chat, $event, $subject, $occasion);
            if (! $post) {
                continue;
            }

            // Spaced from the chat's other posts (Telegram → Posts), so news arriving together goes one by one.
            if ($post->status === TelegramPost::QUEUED) {
                $this->queue->place($post->setRelation('chat', $chat));
            }
            $made++;
        }

        return $made;
    }

    /**
     * The post about this subject for this chat, in the chat's languages, waiting for approval or
     * queued as the chat asks; null when the chat reads none of its languages or already has it.
     */
    public function draft(TelegramChat $chat, string $event, Model $subject, string $occasion = ''): ?TelegramPost
    {
        // A blog post is written in one language: only chats reading that language get it.
        $locales = $subject instanceof Post ? array_values(array_intersect($chat->locales(), [$subject->locale])) : $chat->locales();
        if ($locales === []) {
            return null;
        }

        $parts = array_map(fn (string $locale) => [
            'text' => $this->templates->render($event, $locale, $this->values($event, $subject, $locale)),
            'button' => $this->templates->button($event, $locale),
            'url' => $this->link($event, $subject, $locale),
        ], $locales);

        try {
            return TelegramPost::query()->create([
                'telegram_chat_id' => $chat->id,
                'event' => $event,
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->getKey(),
                'dedupe_key' => implode(':', array_filter([$event, $subject->getMorphClass(), $subject->getKey(), $occasion])),
                'text' => implode("\n\n———\n\n", array_column($parts, 'text')),
                'button_label' => implode(' | ', array_unique(array_column($parts, 'button'))),
                'button_url' => $parts[0]['url'],
                'status' => $chat->requires_approval ? TelegramPost::AWAITING : TelegramPost::QUEUED,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    /**
     * The values for the template's placeholders, in $locale.
     *
     * @return array<string, string|null>
     */
    private function values(string $event, Model $subject, string $locale): array
    {
        $date = fn (?CarbonInterface $day): ?string => $day ? Carbon::parse($day)->locale($locale)->translatedFormat('j F Y') : null;

        return match (true) {
            $subject instanceof Announcement => ['title' => $subject->localized('title', $locale), 'body' => $subject->localized('body', $locale)],
            $subject instanceof Post => ['title' => $subject->title, 'summary' => $subject->seoDescription()],
            $subject instanceof PromoCode => [
                'code' => $subject->code,
                'discount' => $subject->discount_percent.'%',
                'ends_on' => $date($subject->ends_at),
            ],
            default => [],
        } + ['link' => $this->link($event, $subject, $locale)];
    }

    /** Where the post's button leads, in the chat's language. */
    private function link(string $event, Model $subject, string $locale): ?string
    {
        $url = match (true) {
            $subject instanceof Announcement => $subject->url ?: null,
            $subject instanceof Post => $subject->url(),
            $subject instanceof PromoCode => route('pricing'),
            default => null,
        };

        return $url && str_starts_with($url, (string) config('app.url')) ? $this->urls->for($url, $locale) : $url;
    }
}
