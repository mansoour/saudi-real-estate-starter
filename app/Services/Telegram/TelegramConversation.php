<?php

namespace App\Services\Telegram;

use App\Billing\Entitlements;
use App\Billing\FeatureUsage;
use App\Billing\PlanPresenter;
use App\Billing\UsageReport;
use App\Branding\Branding;
use App\Localization\LocalizedUrls;
use App\Models\ChatContact;
use App\Models\ChatMessage;
use App\Models\KnowledgeQuestion;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\TelegramAutoReply;
use App\Models\TelegramBot;
use App\Models\TelegramChat;
use App\Models\User;
use App\Notifications\NotificationCatalog;
use App\Services\Chats\ChatChannels;
use App\Services\Chats\ChatMedia;
use App\Services\Chats\StaffReplies;
use App\Services\Knowledge\KnowledgeAnswerer;
use App\Services\Knowledge\KnowledgeLibrary;
use App\Services\Telegram\App\Screen;
use App\Services\Telegram\App\TelegramApp;
use App\Settings\SettingsService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A private chat with a bot (ADR-015): the commands and buttons, answered in the person's
 * language. Anyone can see the plans and ask questions; a linked member also sees their
 * account, plan and usage, and switches their Telegram notifications. Questions in plain words
 * get a staff auto-reply, else an answer from the knowledge base (ADR-016). The member's app
 * (/app) is here too (TelegramApp): its sections seen, filled in and changed in the chat. Everything said, both ways, is
 * logged for staff, except what is typed into the app's forms and what its screens show.
 * Staff who answer chats also read and answer every conversation here (/inbox, StaffInbox):
 * a reply to a chat alert, or after the Reply button, goes to that person on their channel.
 * Nothing here changes a password, email, payment or account.
 */
class TelegramConversation
{
    /** Commands, in the order the menu shows them. */
    public const COMMANDS = ['start', 'help', 'app', 'tasks', 'plans', 'me', 'settings', 'lang', 'unlink'];

    /** Each command's emoji in /help (staff's own commands by their usual names; any other gets 📌). */
    private const EMOJI = [
        'tasks' => '✅', 'plans' => '🚀', 'me' => '👤',
        'settings' => '🔔', 'unlink' => '🔓', 'lang' => '🌐', 'help' => '❓', 'pricing' => '💳', 'contact' => '💬',
        'extension' => '🧩', 'register' => '📝', 'refund' => '↩️', 'about' => 'ℹ️', 'community' => '👥',
        'help_center' => '📚', 'blog' => '📰', 'faq' => '❔', 'app' => '📱',
    ];

    /** Commands that need a linked account. */
    private const MEMBER_COMMANDS = ['me', 'tasks', 'settings', 'unlink'];

    private TelegramBot $bot;

    private ChatContact $person;

    /** The bot's message a button was pressed on: answers to it replace it. */
    private ?int $editing = null;

    public function __construct(
        private readonly TelegramClient $telegram,
        private readonly TelegramLinks $links,
        private readonly LocalizedUrls $urls,
        private readonly KnowledgeAnswerer $knowledge,
        private readonly ChatChannels $channels,
        private readonly TelegramApp $app,
        private readonly StaffInbox $inbox,
        private readonly StaffReplies $staffReplies,
        private readonly ChatMedia $media,
    ) {}

    /**
     * @param  array<string, mixed>  $update  Telegram's update
     */
    public function handle(TelegramBot $bot, array $update): void
    {
        $this->bot = $bot;

        if (($update['my_chat_member']['chat']['type'] ?? null) === 'private') {
            $this->stoppedOrRestarted($update['my_chat_member']);

            return;
        }

        $message = $update['message'] ?? null;
        $callback = $update['callback_query'] ?? null;
        $from = $message['from'] ?? $callback['from'] ?? null;
        if (! $from || ($from['is_bot'] ?? false) || ($message && ($message['chat']['type'] ?? null) !== 'private')) {
            return;
        }

        // Fetched first, so the alerts about this message can show it.
        $sentPicture = $message !== null && $this->sentFile($message) !== null;
        $image = $sentPicture ? $this->keepFile($message) : null;
        $this->person = $this->remember($from, $image);
        $this->app->using($bot, $this->person);
        // A file sent while a form asks for one is the form's answer, never kept here.
        if ($sentPicture && isset($message['document']) && $this->app->busy()) {
            $this->media->delete($image);
            [$sentPicture, $image] = [false, null];
        }
        // Muted by staff, or Telegram chats switched off: what they send is still logged (never a form's answer), and nothing is answered.
        if ($this->person->muted_at || ! $this->channels->on(ChatContact::TELEGRAM)) {
            if ($sentPicture) {
                $this->logPicture($message, $image);

                return;
            }
            $this->log(ChatMessage::IN, $callback ? 'button' : 'text', $this->app->busy() ? $this->app->logLine() : (string) ($callback['data'] ?? $message['text'] ?? ''));

            return;
        }
        $previous = App::getLocale();
        App::setLocale($this->person->speaks());

        try {
            if ($callback) {
                $data = (string) ($callback['data'] ?? '');
                // A choice under a form's question is an answer: the log keeps the question only.
                $this->log(ChatMessage::IN, 'button', str_starts_with($data, 'f:') && $this->app->busy() ? $this->app->logLine() : $data);
                // A rating answers with a short note on the button, and nothing in the chat.
                if (str_starts_with($data, 'fb:')) {
                    $this->telegram->answerCallback($bot, (string) $callback['id'], $this->feedback(substr($data, 3)));

                    return;
                }
                $this->editing = isset($callback['message']['message_id']) ? (int) $callback['message']['message_id'] : null;
                $this->telegram->answerCallback($bot, (string) $callback['id']);
                $this->button($data);
            } elseif ($sentPicture) {
                $this->logPicture($message, $image);
            } elseif (isset($message['document']) && $this->app->busy()) {
                // A document sent for the form's question.
                $this->log(ChatMessage::IN, 'file', $this->app->logLine());
                $this->show($this->app->file((array) $message['document']));
            } elseif (isset($message['text'])) {
                $text = trim((string) $message['text']);
                // Staff answering someone's chat: a reply to its alert, or after pressing Reply.
                if (! str_starts_with($text, '/') && $this->staffReply($text, $message)) {
                    return;
                }
                if (! str_starts_with($text, '/') && $this->app->busy()) {
                    $this->answerForm($text, (int) ($message['message_id'] ?? 0));

                    return;
                }
                $this->log(ChatMessage::IN, str_starts_with($text, '/') ? 'command' : 'text', $text);
                $this->text($text);
            }
        } finally {
            App::setLocale($previous);
        }
    }

    /**
     * The file a message carries and its kind: a photo (Telegram lists its sizes from smallest to
     * largest), a voice note, audio, a video or video note, a sticker (a still picture) or a document.
     *
     * @param  array<string, mixed>  $message
     * @return array{0: array<string, mixed>, 1: string}|null
     */
    private function sentFile(array $message): ?array
    {
        return match (true) {
            ! empty($message['photo']) => [end($message['photo']), 'image'],
            isset($message['voice']) => [$message['voice'], 'audio'],
            isset($message['audio']) => [$message['audio'], 'audio'],
            isset($message['video']) => [$message['video'], 'video'],
            isset($message['video_note']) => [$message['video_note'], 'video'],
            isset($message['sticker']) && ! ($message['sticker']['is_animated'] ?? false) && ! ($message['sticker']['is_video'] ?? false) => [$message['sticker'], 'sticker'],
            isset($message['document']) => [$message['document'], 'document'],
            default => null,
        };
    }

    /**
     * The file they sent, kept for staff; null when it is too big, not a kept type, or could not
     * be fetched (the message is still logged, and the reason is in the log).
     *
     * @param  array<string, mixed>  $message
     */
    private function keepFile(array $message): ?string
    {
        [$file] = $this->sentFile($message);
        if ((int) ($file['file_size'] ?? 0) > ChatMedia::MAX_BYTES) {
            return null;
        }

        try {
            return $this->media->store($this->telegram->download($this->bot, (string) $file['file_id']), $file['mime_type'] ?? null);
        } catch (TelegramError $error) {
            Log::warning('Telegram file could not be fetched: '.$error->getMessage());

            return null;
        }
    }

    /** @param  array<string, mixed>  $message */
    private function logPicture(array $message, ?string $image): void
    {
        [$file, $kind] = $this->sentFile($message) ?? [[], 'document'];
        $text = trim((string) ($message['caption'] ?? '')) ?: (string) ($file['file_name'] ?? '') ?: ChatMedia::placeholder($kind);
        $this->log(ChatMessage::IN, 'media', $text, ['media_path' => $image]);
    }

    /** Staff asked to see, hear or download a file from a conversation: it comes below it, in this chat. */
    private function showPicture(int $messageId): void
    {
        $message = ChatMessage::query()->with('contact')->whereKey($messageId)->whereNotNull('media_path')->first();
        $file = $this->media->contents($message?->media_path);

        try {
            if ($file === null) {
                throw new TelegramError('file not available', 0);
            }
            $caption = '<b>'.e($message->contact->displayName()).'</b>'.(ChatMedia::placeholderKind($message->body) ? '' : "\n".e(Str::limit((string) $message->body, 800)));
            $this->telegram->sendMedia($this->bot, $this->person->chatId(), (string) $this->media->kind($message->media_path), $file, basename((string) $message->media_path), $caption);
        } catch (TelegramError) {
            $this->editing = null;
            $this->reply(e(__('telegram.staff.conversation.image_unavailable')));
        }
    }

    private function text(string $text): void
    {
        if (! str_starts_with($text, '/')) {
            $this->question($text);

            return;
        }

        // A command leaves any form, or a reply staff were writing, part way.
        $this->app->forget();
        $this->inbox->forgetPending($this->person);
        $command = strtolower(Str::before(Str::after(Str::before($text, ' '), '/'), '@'));
        $argument = trim(Str::after($text, ' ') === $text ? '' : Str::after($text, ' '));
        $this->command($command, $argument);
    }

    private function button(string $data): void
    {
        [$action, $value] = array_pad(explode(':', $data, 2), 2, '');
        if ($action === 'a' || $action === 'cmd' || $action === 'si') {
            // Going elsewhere leaves any form part way.
            $this->app->forget();
        }
        if ($action === 'si' && ! $this->isStaff()) {
            return;
        }
        // Opened from a chat alert: the alert stays, and the conversation comes below it.
        if ($action === 'si' && $this->inbox->isAlert($this->person, $this->editing)) {
            $this->editing = null;
        }

        if ($action === 'si' && str_starts_with($value, 'i:')) {
            $this->showPicture((int) substr($value, 2));

            return;
        }

        match ($action) {
            'a' => $this->show($this->app->open($value)),
            'f' => $this->show($this->app->press($value)),
            'cmd' => $this->command($value, ''),
            'si' => $this->show($this->inbox->open($value, $this->person)),
            'pref' => $this->togglePreference($value),
            'lang' => $this->chooseLanguage($value),
            default => null,
        };
    }

    private function command(string $command, string $argument): void
    {
        if (in_array($command, self::MEMBER_COMMANDS, true) && ! $this->person->user) {
            $this->reply(e(__('telegram.bot.needs_link')), [[[__('telegram.bot.buttons.link'), $this->linkPage()]]]);

            return;
        }

        match ($command) {
            'start' => $this->start($argument),
            'help', 'menu' => $this->reply($this->help(), $this->menu()),
            'me' => $this->account($this->person->user),
            'app' => $this->show($this->app->open('home')),
            'tasks' => $this->show($this->app->open('tsk')),
            'plans' => $this->plans(),
            'settings' => $this->settings($this->person->user),
            'lang' => $this->reply(e(__('telegram.bot.choose_language')), [[['العربية', 'lang:ar'], ['English', 'lang:en']]]),
            'unlink' => $this->unlink($this->person->user),
            'inbox' => $this->isStaff() ? $this->show($this->inbox->open('l:1', $this->person)) : $this->customCommand($command),
            default => $this->customCommand($command),
        };
    }

    /**
     * A question in plain words: a staff auto-reply when one matches, else an AI answer from
     * the knowledge base within today's allowance, else the menu.
     */
    private function question(string $text): void
    {
        // A staff member is talking with them: no automatic answer until the pause ends.
        if ($this->person->ai_paused_until?->isFuture()) {
            return;
        }

        $auto = ! $this->channels->on(ChatContact::TELEGRAM, 'auto_replies') ? null : TelegramAutoReply::query()->where('is_active', true)->whereNotNull('keywords')->orderBy('sort_order')->get()
            ->first(fn (TelegramAutoReply $reply) => $reply->matches($text));
        if ($auto) {
            $this->autoReply($auto);

            return;
        }

        // The team gets no AI answer here (no AI call, nothing filed): they test it in Admin → Knowledge → Chat.
        if ($this->person->isTeam()) {
            $this->reply(e(__('telegram.bot.team_no_ai')));

            return;
        }

        $this->telegram->typing($this->bot, $this->person->chatId());
        $answer = $this->knowledge->ask($text, App::getLocale(), $this->person->user, $this->person->key(), ChatContact::TELEGRAM);
        if (! $this->knowledge->repliesTo($answer, $this->person->key())) {
            return;
        }

        $html = $answer->telegramHtml();
        if (in_array($answer->kind, ['general', 'personal'], true) && app(SettingsService::class)->get('ai.disclaimer')) {
            $html .= "\n\n<i>".e(__('telegram.bot.ai.disclaimer')).'</i>';
        }

        // Logged first, so its buttons can name it (the 👍 / 👎 on an answer).
        $logged = $this->log(ChatMessage::OUT, $answer->kind === 'verified' ? 'verified' : ($answer->answered() || $answer->kind === 'unanswered' ? 'ai' : 'reply'), $html, [
            'knowledge_question_id' => $answer->questionId,
            'confidence' => $answer->confidence,
            'sources' => $answer->sources ?: null,
            'took_ms' => $answer->tookMs,
        ]);

        $buttons = array_map(fn (array $source) => [['📄 '.Str::limit($source['title'], 40), $source['url']]], array_slice($answer->sources, 0, 2));
        $buttons[] = match ($answer->kind) {
            'link_needed' => [[__('telegram.bot.buttons.link'), $this->linkPage()]],
            'not_in_plan' => [[__('telegram.bot.buttons.plans_page'), $this->page(route('pricing'))]],
            'limit_daily' => [[__('telegram.bot.buttons.extra_answers'), $this->page(route('usage.index')).'#packs']],
            'verified', 'general', 'personal' => $this->knowledge->asksForFeedback($answer, $this->person->key())
                ? [['👍', 'fb:up:'.$logged->id], ['👎', 'fb:down:'.$logged->id], [__('telegram.bot.buttons.menu'), 'cmd:menu']]
                : [[__('telegram.bot.buttons.menu'), 'cmd:menu']],
            default => [[__('telegram.bot.buttons.menu'), 'cmd:menu']],
        };

        $this->reply($html, $buttons, logged: $logged);
    }

    /** 👍 or 👎 on an answer: kept on it; a 👎 sends its question to staff for review. */
    private function feedback(string $value): ?string
    {
        [$rating, $id] = array_pad(explode(':', $value, 2), 2, '');
        $message = $this->person->messages()->whereKey((int) $id)->where('direction', ChatMessage::OUT)->first();
        if (! $message || ! in_array($rating, ['up', 'down'], true)) {
            return null;
        }

        if ($message->feedback !== $rating) {
            $message->update(['feedback' => $rating]);
            if ($message->knowledge_question_id && ($question = KnowledgeQuestion::query()->find($message->knowledge_question_id))) {
                $rating === 'down' ? app(KnowledgeLibrary::class)->rateDown($question) : app(KnowledgeLibrary::class)->rateUp($question);
            }
        }

        return (string) __('telegram.bot.feedback.'.$rating);
    }

    private function customCommand(string $command): void
    {
        $custom = TelegramAutoReply::query()->where('is_active', true)->where('command', $command)->first();
        $custom ? $this->autoReply($custom) : $this->reply(e(__('telegram.bot.not_understood')), $this->menu());
    }

    private function autoReply(TelegramAutoReply $auto): void
    {
        $auto->increment('hits');
        $locale = App::getLocale();
        $this->reply($auto->reply($locale), $auto->button_url && $auto->buttonLabel($locale) ? [[[$auto->buttonLabel($locale), $auto->button_url]]] : [], 'auto');
    }

    private function start(string $payload): void
    {
        if (str_starts_with($payload, 'link_') && $this->channels->on(ChatContact::TELEGRAM, 'linking')) {
            $user = $this->links->redeem($this->person, substr($payload, 5));
            $this->person->refresh();
            App::setLocale($this->person->speaks());
            $this->reply($user
                ? e(__('telegram.bot.linked', ['name' => $user->firstName(), 'brand' => app(Branding::class)->name()]))
                : e(__('telegram.bot.link_expired')), $user ? $this->menu() : [[[__('telegram.bot.buttons.link'), $this->linkPage()]]]);

            return;
        }

        [$join, $buttons] = $this->community();
        $this->reply(e(__('telegram.bot.welcome', ['name' => $this->person->first_name ?: '', 'brand' => app(Branding::class)->name()])).$join."\n\n".$this->help(), [...$buttons, ...$this->menu()]);
    }

    /**
     * The site's public groups and channels (approved in Telegram → Chats, with a @username), offered
     * in the welcome: groups to talk with other members, channels for news.
     *
     * @return array{0: string, 1: list<list<array{0: string, 1: string}>>}
     */
    private function community(): array
    {
        $chats = TelegramChat::query()->deliverable()->whereNotNull('username')->orderByRaw("case when type = 'channel' then 1 else 0 end")->get();
        if ($chats->isEmpty()) {
            return ['', []];
        }

        $lines = $chats->map(fn (TelegramChat $chat) => ($chat->type === 'channel' ? '📢 ' : '👥 ').e(__('telegram.bot.join.'.($chat->type === 'channel' ? 'channel' : 'group'), ['name' => '@'.$chat->username])));
        $buttons = $chats->map(fn (TelegramChat $chat) => [[($chat->type === 'channel' ? '📢 ' : '👥 ').'@'.$chat->username, 'https://t.me/'.$chat->username]])->all();

        return ["\n\n<b>".e(__('telegram.bot.join.title')).'</b>'."\n".$lines->implode("\n"), $buttons];
    }

    /**
     * What the bot can do, in sections with a line between them: the app (once linked), the
     * plans, the member's own account, staff's own commands (Telegram → Auto-replies) and the
     * rest, an emoji to each.
     */
    private function help(): string
    {
        $line = fn (string $command, string $text) => (self::EMOJI[$command] ?? '📌').' /'.$command.' — '.e($text);
        $own = fn (array $commands) => array_map(fn (string $command) => $line($command, __("telegram.bot.commands.{$command}")), $commands);
        $sections = [
            'app' => $own($this->person->user ? ['app', 'tasks', 'plans'] : ['plans']),
            'account' => $this->person->user ? $own(['me', 'settings', 'unlink']) : [],
            'about' => TelegramAutoReply::query()->where('is_active', true)->whereNotNull('command')->orderBy('sort_order')->get()
                ->map(fn (TelegramAutoReply $custom) => $line($custom->command, $custom->summary(App::getLocale())))->all(),
            'more' => $own(['lang', 'help']),
        ];

        $text = '<b>🤖 '.e(__('telegram.bot.help_title')).'</b>';
        foreach (array_filter($sections) as $section => $lines) {
            $text .= "\n\n<b>".e(__("telegram.bot.help_sections.{$section}")).'</b>'."\n".implode("\n", $lines);
        }

        return $text;
    }

    /** @return list<list<array{0: string, 1: string}>> */
    private function menu(): array
    {
        // The app first once linked; the plans for everyone.
        $rows = [$this->person->user
            ? [[__('telegram.bot.buttons.app'), 'a:home'], [__('telegram.bot.buttons.tasks'), 'a:tsk']]
            : [[__('telegram.bot.buttons.plans'), 'cmd:plans']]];
        if ($this->person->user) {
            $rows[] = [[__('telegram.bot.buttons.me'), 'cmd:me'], [__('telegram.bot.buttons.settings'), 'cmd:settings']];
        } elseif ($this->channels->on(ChatContact::TELEGRAM, 'linking')) {
            $rows[] = [[__('telegram.bot.buttons.link'), $this->linkPage()]];
        }
        if ($this->isStaff()) {
            $rows[] = [[__('telegram.staff.buttons.inbox'), 'si:l:1']];
        }
        $rows[] = [[__('telegram.bot.buttons.language'), 'cmd:lang'], [__('telegram.bot.buttons.open_site'), $this->page(route('home'))]];

        return $rows;
    }

    /** A linked account of staff who answer chats (Admin → Chats → Inbox). */
    private function isStaff(): bool
    {
        return StaffReplies::allowed($this->person->user);
    }

    /**
     * Sends what staff wrote to the chat it answers, on that chat's channel. False when it is not
     * a staff reply (then it is read as usual).
     *
     * @param  array<string, mixed>  $message
     */
    private function staffReply(string $text, array $message): bool
    {
        if (! $this->isStaff()) {
            return false;
        }
        $target = $this->inbox->target($this->person, isset($message['reply_to_message']['message_id']) ? (int) $message['reply_to_message']['message_id'] : null);
        if (! $target || $target->is($this->person)) {
            return false;
        }

        $this->inbox->forgetPending($this->person);
        $this->log(ChatMessage::IN, 'staff_reply', __('telegram.staff.reply.logged', ['name' => $target->displayName()]));
        try {
            $this->staffReplies->send($target, $this->person->user, mb_substr($text, 0, 3500), 'telegram');
            $this->show($this->inbox->sent($target));
        } catch (RuntimeException $error) {
            $this->show($this->inbox->failed($target, $error->getMessage()));
        }

        return true;
    }

    private function account(User $user): void
    {
        $plan = app(Entitlements::class)->planFor($user);
        $trial = app(FeatureUsage::class)->trial($user);
        $subscription = Subscription::query()->where('user_id', $user->id)->current()->latest('starts_at')->first();

        $lines = ['<b>'.e($user->name).'</b>', e($user->email), ''];
        $lines[] = e(__('telegram.bot.account.plan', ['plan' => $plan?->localized('name') ?? '—']));
        if ($trial && $trial['ends']) {
            $lines[] = e(__($trial['ended'] ? 'telegram.bot.account.trial_ended' : 'telegram.bot.account.trial_until', ['date' => $this->date($trial['ends'])]));
        } elseif ($subscription?->ends_at) {
            $lines[] = e(__('telegram.bot.account.until', ['date' => $this->date($subscription->ends_at)]));
        }

        $usage = array_filter(app(UsageReport::class)->rows($user), fn (array $row) => $row['included']);
        if ($usage !== []) {
            $lines[] = '';
            $lines[] = '<b>'.e(__('telegram.bot.account.usage')).'</b>';
            foreach ($usage as $row) {
                $lines[] = '• '.e($row['name']).': '.($row['limit'] === null ? e(__('telegram.bot.account.unlimited', ['used' => $row['used']])) : $row['used'].' / '.$row['limit']);
            }
        }

        $this->reply(implode("\n", $lines), [
            [[__('telegram.bot.buttons.usage_page'), $this->page(route('usage.index'))], [__('telegram.bot.buttons.account_page'), $this->page(route('profile.edit'))]],
            [[__('telegram.bot.buttons.menu'), 'cmd:menu']],
        ]);
    }

    private function settings(User $user): void
    {
        $preferences = NotificationCatalog::preferences($user);
        $rows = [];
        foreach (NotificationCatalog::grouped($user) as $types) {
            foreach ($types as $type) {
                $rows[] = [[($preferences[$type]['telegram'] ? '✅ ' : '⬜ ').__("notifications.preferences.types.{$type}.label"), 'pref:'.$type]];
            }
        }
        $rows[] = [[__('telegram.bot.buttons.language'), 'cmd:lang'], [__('telegram.bot.buttons.menu'), 'cmd:menu']];

        $this->reply('<b>'.e(__('telegram.bot.settings.title')).'</b>'."\n".e(__('telegram.bot.settings.intro')), $rows);
    }

    /** The public plans with their prices, and the pricing page. */
    private function plans(): void
    {
        $lines = ['<b>'.e(__('telegram.bot.plans.title')).'</b>'];
        foreach (Plan::query()->where('is_public', true)->ordered()->get() as $plan) {
            $lines[] = '• <b>'.e((string) $plan->localized('name')).'</b> — '.e(PlanPresenter::price($plan));
        }

        $this->reply(implode("\n", $lines), [[[__('telegram.bot.buttons.plans_page'), $this->page(route('pricing'))], [__('telegram.bot.buttons.menu'), 'cmd:menu']]]);
    }

    private function togglePreference(string $type): void
    {
        $user = $this->person->user;
        if (! $user || ! NotificationCatalog::receives($user, $type)) {
            return;
        }

        $saved = $user->notification_preferences ?? [];
        $saved[$type]['telegram'] = ! NotificationCatalog::preferences($user)[$type]['telegram'];
        $user->forceFill(['notification_preferences' => $saved])->save();

        $this->settings($user->refresh());
    }

    private function chooseLanguage(string $locale): void
    {
        if (! in_array($locale, ['ar', 'en'], true)) {
            return;
        }

        $this->person->update(['locale' => $locale]);
        App::setLocale($locale);
        $this->editing = null;
        $this->reply(e(__('telegram.bot.language_set')), $this->menu());
    }

    private function unlink(User $user): void
    {
        $this->links->unlink($user);
        $this->person->refresh();
        $this->reply(e(__('telegram.bot.unlinked')), $this->menu());
    }

    /**
     * @param  array<string, mixed>  $member
     */
    private function stoppedOrRestarted(array $member): void
    {
        $person = ChatContact::query()->onTelegram($this->bot)->where('external_id', (string) ($member['chat']['id'] ?? 0))->first();
        $person?->update(['blocked_at' => ($member['new_chat_member']['status'] ?? null) === 'kicked' ? now() : null]);
    }

    /**
     * @param  array<string, mixed>  $from
     */
    private function remember(array $from, ?string $image = null): ChatContact
    {
        $person = ChatContact::query()->firstOrNew(['channel' => ChatContact::TELEGRAM, 'telegram_bot_id' => $this->bot->id, 'external_id' => (string) $from['id']]);
        $person->firstMedia = $image;
        $person->fill([
            'username' => $from['username'] ?? null,
            'first_name' => $from['first_name'] ?? null,
            'last_name' => $from['last_name'] ?? null,
            'language_code' => $from['language_code'] ?? $person->language_code,
            'last_seen_at' => now(),
            'blocked_at' => null,
        ])->save();

        return $person->load('user');
    }

    /**
     * An answer typed into the app's form: logged as the question it answers, never the
     * answer; a secret (a passport number) is also removed from the chat once taken.
     */
    private function answerForm(string $text, int $messageId): void
    {
        $this->log(ChatMessage::IN, 'text', $this->app->logLine());
        $secret = $this->app->secret();
        $this->show($this->app->typed($text));
        if ($secret && $messageId > 0) {
            $this->telegram->deleteMessage($this->bot, $this->person->chatId(), $messageId);
        }
    }

    /** A screen of the app: the log keeps its name only (it shows the member's own information). */
    private function show(Screen $screen): void
    {
        $this->reply($screen->html, $screen->buttons, 'reply', $this->log(ChatMessage::OUT, 'reply', '📱 '.($screen->logAs ?? '')));
    }

    /**
     * Sends (or, after a button press, replaces) the bot's answer, and logs it.
     *
     * @param  list<list<array{0: string, 1: string}>>  $buttons
     */
    private function reply(string $html, array $buttons = [], string $kind = 'reply', ?ChatMessage $logged = null): void
    {
        $logged ?? $this->log(ChatMessage::OUT, $kind, $html);

        try {
            if ($this->editing !== null) {
                $this->telegram->editWithButtons($this->bot, $this->person->chatId(), $this->editing, $html, $buttons);
            } else {
                $this->telegram->sendWithButtons($this->bot, $this->person->chatId(), $html, $buttons);
            }
        } catch (TelegramError $error) {
            if ($error->getCode() === 403) {
                $this->person->update(['blocked_at' => now()]);
            } elseif ($this->editing !== null && ! str_contains($error->getMessage(), 'not modified')) {
                // The message is too old to edit: answer below it instead.
                $this->editing = null;
                $this->telegram->sendWithButtons($this->bot, $this->person->chatId(), $html, $buttons);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $details  for answers: the question, sources, confidence, time
     */
    private function log(string $direction, string $kind, string $body, array $details = []): ChatMessage
    {
        return $this->person->messages()->create(['direction' => $direction, 'kind' => $kind, 'body' => mb_substr(trim(strip_tags($body)), 0, 4000), ...$details]);
    }

    /** A page of the site in the person's language. */
    private function page(string $url): string
    {
        return $this->urls->for($url, App::getLocale());
    }

    /** Where members link their account (Account → Notifications). */
    /**
     * The same way to link as from the website: sign in to the site if needed, then the bot opens again
     * with a one-time code, and pressing Start links the account.
     */
    private function linkPage(): string
    {
        return $this->page(route('telegram.connect'));
    }

    private function date(mixed $day): string
    {
        return Carbon::parse($day)->timezone(config('saas.business_timezone'))->locale(App::getLocale())->translatedFormat('j F Y');
    }
}
