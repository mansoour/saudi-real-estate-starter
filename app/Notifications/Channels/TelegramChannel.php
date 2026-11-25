<?php

namespace App\Notifications\Channels;

use App\Models\ChatContact;
use App\Models\ChatMessage;
use App\Models\User;
use App\Notifications\NotificationCatalog;
use App\Services\Chats\ChatMedia;
use App\Services\Chats\StaffReplies;
use App\Services\Telegram\TelegramClient;
use App\Services\Telegram\TelegramError;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\App;

/**
 * Member notifications on Telegram (ADR-015): sent by the members bot (staff alerts by the bot chosen
 * for them in Admin → Staff alerts) to the member's linked
 * Telegram account, in the language the bot speaks to them, with a button to the page, and
 * logged with their chat. A staff alert about someone's chat can be answered by replying to it
 * (TelegramConversation). Someone who stopped the bot is marked blocked and gets nothing more.
 */
class TelegramChannel
{
    public function __construct(private readonly TelegramClient $telegram, private readonly ChatMedia $media) {}

    public function send(User $notifiable, Notification $notification): void
    {
        $bot = NotificationCatalog::telegramBot(property_exists($notification, 'type') ? $notification->type : null);
        $person = $bot ? ChatContact::query()->onTelegram($bot)->reachable()->with(['bot', 'user'])->where('user_id', $notifiable->id)->latest('linked_at')->first() : null;
        if (! $person || ! method_exists($notification, 'toTelegram')) {
            return;
        }

        $previous = App::getLocale();
        App::setLocale($person->speaks());

        try {
            /** @var array{text: string, button: ?string, url: ?string} $message */
            $message = $notification->toTelegram($notifiable);
            $about = $this->conversation($notification, $notifiable);
            if ($about) {
                // About someone's chat: staff answer it by replying to this message, or read it here.
                $text = $message['text']."\n\n<i>".e(__('telegram.staff.reply_hint')).'</i>';
                $buttons = array_values(array_filter([
                    [[__('telegram.staff.buttons.read'), 'si:v:'.$about->id]],
                    $message['url'] ? [[(string) $message['button'], $message['url']]] : null,
                ]));
                $path = $notification->params['media'] ?? null;
                $file = $this->media->contents($path);
                $sent = $file !== null ? $this->withMedia($person, (string) $path, $file, $text, $buttons) : null;
                $sent ??= $this->telegram->sendWithButtons($person->bot, $person->chatId(), $text, $buttons);
            } else {
                $sent = $this->telegram->sendMessage($person->bot, $person->chatId(), $message['text'], $message['url'] ? $message['button'] : null, $message['url']);
            }
            $type = property_exists($notification, 'type') ? $notification->type : null;
            $person->messages()->create([
                'direction' => ChatMessage::OUT, 'kind' => 'notification',
                // A staff alert can carry billing or member details meant for its chosen roles only.
                'body' => $type !== null && NotificationCatalog::isStaffAlert($type)
                    ? __('notifications.staff_alert_logged', ['type' => $type])
                    : mb_substr(strip_tags($message['text']), 0, 4000),
                'about_chat_contact_id' => $about?->id, 'external_id' => $about && isset($sent['message_id']) ? (string) $sent['message_id'] : null,
            ]);
        } catch (TelegramError $error) {
            if ($error->getCode() === 403) {
                $person->update(['blocked_at' => now()]);

                return;
            }

            throw $error;
        } finally {
            App::setLocale($previous);
        }
    }

    /**
     * The alert with the file someone sent (a picture, voice note, video or document, played the
     * way Telegram plays it); null when Telegram would not take the file, so the alert still goes
     * as words. Someone who stopped the bot is handled like any other send.
     *
     * @param  list<list<array{0: string, 1: string}>>  $buttons
     * @return array<string, mixed>|null
     */
    private function withMedia(ChatContact $person, string $path, string $file, string $text, array $buttons): ?array
    {
        try {
            return $this->telegram->sendMedia($person->bot, $person->chatId(), (string) $this->media->kind($path), $file, basename($path), $text, $buttons);
        } catch (TelegramError $error) {
            if ($error->getCode() === 403) {
                throw $error;
            }

            return null;
        }
    }

    /** The chat a staff alert is about, when the one alerted may answer chats. */
    private function conversation(Notification $notification, User $notifiable): ?ChatContact
    {
        $id = property_exists($notification, 'params') ? ($notification->params['chat_contact_id'] ?? null) : null;

        return $id && StaffReplies::allowed($notifiable) ? ChatContact::query()->find((int) $id) : null;
    }
}
