<?php

namespace App\Services\WhatsApp;

use App\Branding\Branding;
use App\Localization\LocalizedUrls;
use App\Models\ChatContact;
use App\Models\ChatMessage;
use App\Models\KnowledgeQuestion;
use App\Models\TelegramAutoReply;
use App\Services\Chats\ChatChannels;
use App\Services\Chats\ChatMedia;
use App\Services\Knowledge\KnowledgeAnswerer;
use App\Services\Knowledge\KnowledgeLibrary;
use App\Settings\SettingsService;
use App\Store\Orders\OrderWhatsApp;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * A WhatsApp chat (ADR-016), answered only because the person just wrote (WhatsApp's 24-hour
 * window). Everything they send is logged with their number. Then, in order: a 👍 / 👎 on an
 * answer; the code that links their account; "menu" for what the site can do; a staff
 * auto-reply; else an answer from the knowledge base (general for everyone, personal for a
 * linked member within their plan), followed now and then by 👍 / 👎 buttons. Nothing is answered while the
 * channel is off, the person is muted, or staff are talking with them (the pause).
 */
class WhatsAppConversation
{
    /** Words that show what the site can do. */
    private const MENU_WORDS = ['menu', 'help', 'start', 'قائمة', 'القائمة', 'مساعدة', 'ابدأ'];

    private ChatContact $contact;

    public function __construct(
        private readonly YCloudClient $ycloud,
        private readonly WhatsAppLinks $links,
        private readonly KnowledgeAnswerer $knowledge,
        private readonly ChatChannels $channels,
        private readonly LocalizedUrls $urls,
        private readonly ChatMedia $media,
    ) {}

    /**
     * @param  array<string, mixed>  $inbound  YCloud's whatsappInboundMessage
     */
    public function handle(array $inbound): void
    {
        $number = preg_replace('/\D/', '', (string) ($inbound['from'] ?? ''));
        if ($number === '') {
            return;
        }

        [$kind, $text] = $this->content($inbound);
        // Fetched first, so the alerts about this message can show it.
        $image = $this->picture($inbound);
        $this->contact = $this->remember($number, $inbound, $text, $image);
        $this->contact->messages()->create(['direction' => ChatMessage::IN, 'kind' => $kind, 'body' => mb_substr($text, 0, 4000), 'media_path' => $image, 'external_id' => $inbound['wamid'] ?? $inbound['id'] ?? null]);

        if ($this->contact->muted_at || ! $this->channels->on(ChatContact::WHATSAPP) || ! $this->ycloud->configured()) {
            return;
        }

        $previous = App::getLocale();
        App::setLocale($this->contact->speaks());

        try {
            $this->answer($kind, trim($text));
        } finally {
            App::setLocale($previous);
        }
    }

    private function answer(string $kind, string $text): void
    {
        if ($kind === 'button' && str_starts_with($text, 'fb:')) {
            $this->feedback(substr($text, 3));

            return;
        }

        // A shop order's confirmation: its Confirm or Cancel button.
        if ($kind === 'button' && str_starts_with($text, 'cod:')) {
            $reply = app(OrderWhatsApp::class)->answer($text, (string) $this->contact->phone);
            if ($reply !== null) {
                $this->send($reply);
            }

            return;
        }

        if (preg_match(WhatsAppLinks::PATTERN, $text, $match) && $this->channels->on(ChatContact::WHATSAPP, 'linking')) {
            $user = $this->links->redeem($this->contact, $match[1]);
            $this->send($user
                ? __('whatsapp.linked', ['name' => $user->firstName(), 'brand' => app(Branding::class)->name()])
                : __('whatsapp.link_expired', ['url' => $this->page(route('notifications.settings'))]));

            return;
        }

        if (in_array(Str::lower(trim($text, " \t\n.!؟?")), self::MENU_WORDS, true)) {
            $this->send(__('whatsapp.welcome', ['brand' => app(Branding::class)->name(), 'url' => $this->page(route('home'))]));

            return;
        }

        if ($kind !== 'text' && $kind !== 'button') {
            $this->send(__('whatsapp.text_only'));

            return;
        }

        // A staff member is talking with them: no automatic answer until the pause ends.
        if ($this->contact->ai_paused_until?->isFuture()) {
            return;
        }

        if ($this->channels->on(ChatContact::WHATSAPP, 'auto_replies') && ($auto = $this->autoReply($text))) {
            $auto->increment('hits');
            $reply = $auto->reply(App::getLocale()).($auto->button_url ? "\n\n".$auto->button_url : '');
            $this->send($reply, 'auto');

            return;
        }

        // The team gets no AI answer here (no AI call, nothing filed): they test it in Admin → Knowledge → Chat.
        if ($this->contact->isTeam()) {
            $this->send(__('whatsapp.team_no_ai'), 'reply');

            return;
        }

        $answer = $this->knowledge->ask($text, App::getLocale(), $this->contact->user, $this->contact->key(), ChatContact::WHATSAPP);
        if (! $this->knowledge->repliesTo($answer, $this->contact->key())) {
            return;
        }

        $reply = $answer->whatsappText();
        foreach (array_slice($answer->sources, 0, 2) as $source) {
            $reply .= "\n\n📄 ".$source['title']."\n".$source['url'];
        }
        $reply .= match ($answer->kind) {
            'link_needed' => "\n\n".$this->page(route('notifications.settings')).'#whatsapp',
            'not_in_plan' => "\n\n".$this->page(route('pricing')),
            'limit_daily' => "\n\n".$this->page(route('usage.index')).'#packs',
            default => '',
        };
        if (in_array($answer->kind, ['general', 'personal'], true) && app(SettingsService::class)->get('ai.disclaimer')) {
            $reply .= "\n\n_".__('telegram.bot.ai.disclaimer').'_';
        }

        $logged = $this->send($reply, $answer->kind === 'verified' ? 'verified' : ($answer->answered() || $answer->kind === 'unanswered' ? 'ai' : 'reply'), [
            'knowledge_question_id' => $answer->questionId,
            'confidence' => $answer->confidence,
            'sources' => $answer->sources ?: null,
            'took_ms' => $answer->tookMs,
        ]);

        if ($logged && $this->knowledge->asksForFeedback($answer, $this->contact->key())) {
            $this->buttons(__('whatsapp.feedback.ask'), ['fb:up:'.$logged->id => __('whatsapp.feedback.up'), 'fb:down:'.$logged->id => __('whatsapp.feedback.down')]);
        }
    }

    /** 👍 or 👎 on an answer: kept on it; a 👎 sends its question to staff for review. */
    private function feedback(string $value): void
    {
        [$rating, $id] = array_pad(explode(':', $value, 2), 2, '');
        $message = $this->contact->messages()->whereKey((int) $id)->where('direction', ChatMessage::OUT)->first();
        if (! $message || ! in_array($rating, ['up', 'down'], true)) {
            return;
        }

        if ($message->feedback !== $rating) {
            $message->update(['feedback' => $rating]);
            if ($message->knowledge_question_id && ($question = KnowledgeQuestion::query()->find($message->knowledge_question_id))) {
                $rating === 'down' ? app(KnowledgeLibrary::class)->rateDown($question) : app(KnowledgeLibrary::class)->rateUp($question);
            }
        }
        $this->send(__('telegram.bot.feedback.'.$rating));
    }

    /** A staff reply for this message: its words, or its command typed without a slash. */
    private function autoReply(string $text): ?TelegramAutoReply
    {
        $command = Str::lower(ltrim(trim($text), '/'));

        return TelegramAutoReply::query()->where('is_active', true)->orderBy('sort_order')->get()
            ->first(fn (TelegramAutoReply $reply) => ($reply->command && $reply->command === $command) || ($reply->keywords && $reply->matches($text)));
    }

    /**
     * What they sent: text, a button they pressed (its id), or something else (a picture, a voice
     * note…), logged by its kind.
     *
     * @param  array<string, mixed>  $inbound
     * @return array{0: string, 1: string}
     */
    private function content(array $inbound): array
    {
        $type = (string) ($inbound['type'] ?? 'text');

        return match ($type) {
            'text' => ['text', (string) ($inbound['text']['body'] ?? '')],
            'interactive' => ['button', (string) ($inbound['interactive']['button_reply']['id'] ?? $inbound['interactive']['list_reply']['id'] ?? $inbound['interactive']['button_reply']['title'] ?? '')],
            'button' => ['button', (string) ($inbound['button']['payload'] ?? $inbound['button']['text'] ?? '')],
            'image', 'video', 'audio', 'document', 'sticker' => ['media', trim((string) ($inbound[$type]['caption'] ?? '')) ?: trim((string) ($inbound[$type]['filename'] ?? '')) ?: ChatMedia::placeholder($type)],
            default => ['media', '['.$type.']'],
        };
    }

    /**
     * The file they sent (a picture, voice note or audio, video, document or sticker), kept for
     * staff; null when there is none, it is not a kept type, or it could not be fetched (the
     * message is still logged, and the reason is in the log).
     *
     * @param  array<string, mixed>  $inbound
     */
    private function picture(array $inbound): ?string
    {
        $type = (string) ($inbound['type'] ?? '');
        $link = (string) ($inbound[$type]['link'] ?? '');
        if (! in_array($type, ['image', 'audio', 'video', 'document', 'sticker'], true) || $link === '') {
            return null;
        }

        try {
            return $this->media->store($this->ycloud->download($link), $inbound[$type]['mime_type'] ?? null);
        } catch (WhatsAppError $error) {
            Log::warning('WhatsApp file could not be fetched: '.$error->getMessage());

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $inbound
     */
    private function remember(string $number, array $inbound, string $text, ?string $image = null): ChatContact
    {
        $contact = ChatContact::query()->firstOrNew(['channel' => ChatContact::WHATSAPP, 'external_id' => $number, 'telegram_bot_id' => null]);
        $contact->firstMedia = $image;
        $contact->fill([
            'phone' => '+'.$number,
            'first_name' => $inbound['customerProfile']['name'] ?? $contact->first_name,
            // Their language as they write it, until they or their account say otherwise.
            'language_code' => preg_match('/\p{Arabic}/u', $text) ? 'ar' : ($contact->language_code ?? (preg_match('/\p{Latin}/u', $text) ? 'en' : 'ar')),
            'last_seen_at' => now(),
            'blocked_at' => null,
        ])->save();

        return $contact->load('user');
    }

    /**
     * Sends a text and logs it; null when WhatsApp refused it (the reason is logged).
     *
     * @param  array<string, mixed>  $details
     */
    private function send(string $text, string $kind = 'reply', array $details = []): ?ChatMessage
    {
        try {
            $sent = $this->ycloud->sendText((string) $this->contact->phone, $text);
        } catch (WhatsAppError $error) {
            Log::warning('WhatsApp reply refused', ['contact' => $this->contact->id, 'reason' => $error->getMessage()]);

            return null;
        }

        return $this->contact->messages()->create(['direction' => ChatMessage::OUT, 'kind' => $kind, 'body' => mb_substr($text, 0, 4000), 'external_id' => $sent['id'] ?? null, ...$details]);
    }

    /**
     * @param  array<string, string>  $buttons
     */
    private function buttons(string $text, array $buttons): void
    {
        try {
            $this->ycloud->sendButtons((string) $this->contact->phone, $text, $buttons);
        } catch (WhatsAppError $error) {
            Log::warning('WhatsApp buttons refused', ['contact' => $this->contact->id, 'reason' => $error->getMessage()]);
        }
    }

    private function page(string $url): string
    {
        return $this->urls->for($url, App::getLocale());
    }
}
