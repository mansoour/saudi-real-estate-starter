<?php

namespace App\Notifications\Channels;

use App\Models\ChatContact;
use App\Models\ChatMessage;
use App\Models\User;
use App\Notifications\NotificationCatalog;
use App\Services\Chats\ChatChannels;
use App\Services\WhatsApp\WhatsAppError;
use App\Services\WhatsApp\YCloudClient;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;

/**
 * Member notifications on WhatsApp (ADR-016): sent as the approved template set in Admin →
 * Chats → Channels (WhatsApp allows nothing else outside the 24 hours after the person wrote;
 * each is paid), with two values: the notification's title and its text. Off until YCloud
 * allows templates. A refused message is logged, not retried.
 */
class WhatsAppChannel
{
    public function __construct(private readonly YCloudClient $ycloud, private readonly ChatChannels $channels) {}

    public function send(User $notifiable, Notification $notification): void
    {
        if (! NotificationCatalog::onWhatsApp($notifiable) || ! method_exists($notification, 'toTelegram')) {
            return;
        }
        $contact = ChatContact::query()->where('channel', ChatContact::WHATSAPP)->reachable()->with('user')->where('user_id', $notifiable->id)->latest('linked_at')->first();
        if (! $contact) {
            return;
        }

        $previous = App::getLocale();
        App::setLocale($contact->speaks());

        try {
            // The same title and text as on Telegram, without its formatting.
            $message = $notification->toTelegram($notifiable);
            [$title, $body] = array_pad(explode("\n\n", strip_tags(html_entity_decode($message['text'])), 2), 2, '');
            $sent = $this->ycloud->sendTemplate((string) $contact->phone, $this->channels->value('whatsapp', 'template'), $this->channels->value('whatsapp', 'template_language') ?: 'ar', [$title, $body !== '' ? $body : $title]);
            $contact->messages()->create(['direction' => ChatMessage::OUT, 'kind' => 'notification', 'body' => mb_substr(trim($title."\n\n".$body), 0, 4000), 'external_id' => $sent['id'] ?? null]);
        } catch (WhatsAppError $error) {
            Log::warning('WhatsApp notification refused', ['contact' => $contact->id, 'reason' => $error->getMessage()]);
        } finally {
            App::setLocale($previous);
        }
    }
}
