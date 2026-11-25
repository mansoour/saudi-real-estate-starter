<?php

namespace App\Console\Commands;

use App\Branding\Branding;
use App\Models\Post;
use App\Models\TelegramBot;
use App\Models\TelegramChat;
use App\Models\TelegramPost;
use App\Services\Telegram\TelegramPostQueue;
use App\Support\SitePages;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;

#[Signature('saas:telegram-starter-posts')]
#[Description('A first batch for each approved channel and group: posts about what the site offers, two a day from tomorrow')]
class TelegramStarterPostsCommand extends Command
{
    /** The posts about the site (the bot's launch first), two a day from tomorrow (their words in lang/*\/telegram.php, starter). */
    public const IDEAS = ['bot', 'start', 'plans', 'tasks', 'assistant', 'extension', 'community', 'blog'];

    /** Posting hours, business timezone. */
    private const IDEA_HOURS = [13, 19];

    /**
     * Run once; running again adds only what is not there yet. Each chat gets them in its languages,
     * at 13:00 and 19:00, waiting for approval where the chat asks for it (approving sends them in
     * the next free slot).
     */
    public function handle(TelegramPostQueue $queue): int
    {
        $tz = config('saas.business_timezone');
        $values = $this->values();
        $made = 0;

        // No post about the community while it is switched off or hidden.
        $ideas = array_values(array_filter(self::IDEAS, fn (string $idea) => $idea !== 'community' || app(SitePages::class)->url('community')));

        foreach (TelegramChat::query()->deliverable()->get() as $chat) {
            foreach ($ideas as $index => $idea) {
                $day = now($tz)->addDays(1 + intdiv($index, count(self::IDEA_HOURS)))->setTime(self::IDEA_HOURS[$index % count(self::IDEA_HOURS)], 0);
                if ($post = $this->idea($chat, $idea, $values)) {
                    $this->place($post, $queue, $day);
                    $made++;
                }
            }
        }

        $this->info("Posts made: {$made}.");

        return self::SUCCESS;
    }

    private function place(TelegramPost $post, TelegramPostQueue $queue, CarbonInterface $at): void
    {
        if ($post->status === TelegramPost::QUEUED) {
            $queue->place($post, $at->copy()->utc());
        }
    }

    /** A post about the site in the chat's languages, once per chat. */
    private function idea(TelegramChat $chat, string $idea, array $values): ?TelegramPost
    {
        $parts = array_map(fn (string $locale) => [
            'text' => $this->text($idea, $locale, $values),
            'button' => (string) __("telegram.starter.{$idea}.button", [], $locale),
        ], $chat->locales());

        try {
            return TelegramPost::query()->create([
                'telegram_chat_id' => $chat->id, 'event' => 'manual', 'dedupe_key' => 'starter:'.$idea,
                'text' => implode("\n\n———\n\n", array_column($parts, 'text')),
                'button_label' => implode(' | ', array_unique(array_column($parts, 'button'))),
                'button_url' => $this->url($idea),
                'status' => $chat->requires_approval ? TelegramPost::AWAITING : TelegramPost::QUEUED,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    /** The post's words (escaped), with the site's name and, for the blog, its latest articles. */
    private function text(string $idea, string $locale, array $values): string
    {
        $lines = match ($idea) {
            'blog' => Post::query()->published()->where('locale', $locale)->latest('published_at')->limit(3)->pluck('title')->map(fn ($title) => '• '.$title)->implode("\n"),
            default => '',
        };
        $values['brand'] = app(Branding::class)->name($locale);
        $text = e((string) __("telegram.starter.{$idea}.text", [...$values, 'lines' => $lines], $locale));

        return '<b>'.e((string) __("telegram.starter.{$idea}.title", ['brand' => $values['brand']], $locale)).'</b>'."\n\n".$text;
    }

    /** @return array<string, int|string> */
    private function values(): array
    {
        return ['bot' => '@'.(TelegramBot::forMembers()?->username ?? 'example_bot')];
    }

    private function url(string $idea): string
    {
        return match ($idea) {
            'bot' => 'https://t.me/'.(TelegramBot::forMembers()?->username ?? 'example_bot'),
            'start' => url('/app/start'),
            'plans' => route('pricing'),
            'tasks' => url('/app/tasks'),
            'assistant' => url('/app/assistant'),
            'extension' => route('extension'),
            'community' => route('community.index'),
            default => route('blog.index'),
        };
    }
}
