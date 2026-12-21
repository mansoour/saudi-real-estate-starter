<?php

namespace App\Notifications;

use App\Models\Announcement;
use App\Models\ChatContact;
use App\Models\RequestForm;
use App\Models\SupportConversation;
use App\Services\Chats\ChatMedia;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

/**
 * Turns stored notifications into text in the current language, for the bell, the
 * notifications page, the API and emails.
 */
class NotificationPresenter
{
    /**
     * @param  array<string, scalar|null>  $params
     * @return array{title: string, body: string}
     */
    public function text(string $type, array $params): array
    {
        if ($type === 'staff_chat_message' && ($kind = ChatMedia::placeholderKind($params['message'] ?? null))) {
            $params['message'] = __('chats.admin.inbox.media.'.$kind);
        }

        if ($type === 'announcement') {
            $announcement = Announcement::query()->find($params['announcement'] ?? 0);

            return [
                'title' => $announcement?->localized('title') ?? __('notifications.types.announcement.title'),
                'body' => $announcement?->localized('body') ?? '',
            ];
        }

        if ($type === 'security') {
            $event = (string) ($params['event'] ?? 'changed');

            return [
                'title' => __("notifications.security.{$event}.title"),
                'body' => __("notifications.security.{$event}.body", $params),
            ];
        }

        // A contact-form topic is a code; a support email brings its own subject, shown as written.
        if (isset($params['topic']) && in_array($params['topic'], SupportConversation::TOPICS, true)) {
            $params['topic'] = __('public.contact.topics.'.$params['topic']);
        }
        if (isset($params['channel']) && in_array($params['channel'], ChatContact::CHANNELS, true)) {
            $params['channel'] = __('chats.admin.channels.names.'.$params['channel']);
        }
        if (isset($params['question_status'])) {
            $params['question_status'] = __('knowledge.admin.questions.statuses.'.$params['question_status']);
        }
        if (isset($params['request_kind'])) {
            $params['request_kind'] = in_array($params['request_kind'], config('real_estate.request_kinds'), true)
                ? __('requests.kinds.'.$params['request_kind'])
                : (RequestForm::nameOf((string) $params['request_kind']) ?? $params['request_kind']);
        }
        if (isset($params['email_status'])) {
            $params['email_status'] = __('admin.emails.statuses.'.$params['email_status']);
        }
        if (isset($params['checks'])) {
            $params['checks'] = implode(', ', array_map(fn ($check) => __('admin.health.checks.'.$check), explode(',', (string) $params['checks'])));
        }

        return [
            'title' => __("notifications.types.{$type}.title", $params),
            'body' => __("notifications.types.{$type}.body", $params),
        ];
    }

    /**
     * @return array{id: string, type: string, icon: string, title: string, body: string, url: string|null, read: bool, created_at: string, ago: string}
     */
    public function present(DatabaseNotification $notification): array
    {
        $data = $notification->data;
        $type = (string) ($data['type'] ?? 'announcement');
        $text = $this->text($type, (array) ($data['params'] ?? []));

        return [
            'id' => $notification->id,
            'type' => $type,
            'icon' => NotificationCatalog::icon($type),
            'title' => $text['title'],
            'body' => $text['body'],
            'url' => $data['url'] ?? null,
            'read' => $notification->read_at !== null,
            'created_at' => $notification->created_at->toIso8601String(),
            'ago' => $notification->created_at->locale(app()->getLocale())->diffForHumans(),
        ];
    }

    /**
     * @param  Collection<int, DatabaseNotification>  $notifications
     * @return list<array<string, mixed>>
     */
    public function presentAll(Collection $notifications): array
    {
        return $notifications->map(fn (DatabaseNotification $notification) => $this->present($notification))->values()->all();
    }
}
