<?php

namespace App\Services\Studio;

use App\Jobs\SendTelegramPost;
use App\Models\SocialPost;
use App\Models\TelegramChat;
use App\Models\TelegramPost;
use App\Services\Chats\ChatChannels;
use App\Services\Telegram\TelegramTemplates;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Sends an approved Studio post at its time: on X in its language, with its picture and a link
 * tagged as this post from X; and to every Telegram channel or group that receives Studio posts,
 * in the chat's language, with the picture (a chat that wants each post approved gets it for
 * approval first). What each platform answered is kept on the post.
 */
class Publisher
{
    /** Picture sizes each platform shows best, in order. */
    private const PREFERRED = ['x' => ['wide', 'square', 'portrait'], 'telegram' => ['square', 'portrait', 'wide']];

    public function __construct(private readonly XClient $x, private readonly PostWriter $writer, private readonly TelegramTemplates $templates) {}

    /** @return array<string, array<string, mixed>> each channel's result */
    public function publish(SocialPost $post): array
    {
        $results = [];
        foreach ($post->channels ?? [] as $channel) {
            $results[$channel] = match ($channel) {
                'x' => $this->toX($post),
                'telegram' => $this->toTelegram($post),
                default => ['status' => 'failed', 'error' => 'unknown channel'],
            } + ['at' => now()->toIso8601String()];
        }
        $failed = collect($results)->contains(fn (array $result) => $result['status'] === 'failed');

        // A failure leaves it approved for staff to look at and schedule again; otherwise it is posted.
        $post->update([
            'results' => $results,
            'status' => $failed ? 'ready' : 'posted',
            'posted_at' => $failed ? $post->posted_at : now(),
            'posted_url' => $results['x']['url'] ?? $post->posted_url,
        ]);

        return $results;
    }

    /** @return array<string, mixed> */
    private function toX(SocialPost $post): array
    {
        if (! $this->x->configured()) {
            return ['status' => 'failed', 'error' => __('studio.publish.x_off')];
        }
        $text = trim((string) ($post->post_locale === 'en' ? $post->text_en : $post->text_ar));
        if ($text === '') {
            return ['status' => 'failed', 'error' => __('studio.publish.no_text')];
        }
        $link = $this->writer->link($post, $post->post_locale, 'x');
        $image = $post->imageFor($post->post_locale, self::PREFERRED['x']);

        try {
            $url = $this->x->post(trim($text."\n".$link), $image ? Storage::disk('media')->get($image) : null);
        } catch (RuntimeException $exception) {
            return ['status' => 'failed', 'error' => $exception->getMessage()];
        }

        return ['status' => 'sent', 'url' => $url];
    }

    /** @return array<string, mixed> */
    private function toTelegram(SocialPost $post): array
    {
        // Channel posts switched off in Chats → Channels: nothing goes to Telegram.
        $chats = app(ChatChannels::class)->on('telegram', 'posts')
            ? TelegramChat::query()->deliverable()->with('bot')->get()->filter(fn (TelegramChat $chat) => $chat->wants('studio'))
            : collect();
        $made = 0;
        foreach ($chats as $chat) {
            $locales = array_values(array_filter($chat->locales(), fn (string $locale) => filled($locale === 'ar' ? $post->text_ar : $post->text_en)));
            if ($locales === []) {
                continue;
            }
            $text = implode("\n\n———\n\n", array_map(fn (string $locale) => $this->templates->render('studio', $locale, [
                'text' => $locale === 'ar' ? $post->text_ar : $post->text_en,
            ]), $locales));

            try {
                $telegramPost = TelegramPost::query()->create([
                    'telegram_chat_id' => $chat->id,
                    'event' => 'studio',
                    'subject_type' => $post->getMorphClass(),
                    'subject_id' => $post->id,
                    'dedupe_key' => 'studio:'.$post->id.':'.$chat->id,
                    'text' => $text,
                    'button_label' => $this->templates->button('studio', $locales[0]),
                    'button_url' => $this->writer->link($post, $locales[0], 'telegram'),
                    'image_path' => $post->imageFor($locales[0], self::PREFERRED['telegram']),
                    'status' => $chat->requires_approval ? TelegramPost::AWAITING : TelegramPost::QUEUED,
                ]);
            } catch (UniqueConstraintViolationException) {
                continue;
            }
            if ($telegramPost->status === TelegramPost::QUEUED) {
                SendTelegramPost::dispatch($telegramPost->id);
            }
            $made++;
        }

        return $made > 0 ? ['status' => 'queued', 'chats' => $made] : ['status' => 'failed', 'error' => __('studio.publish.no_chats')];
    }
}
