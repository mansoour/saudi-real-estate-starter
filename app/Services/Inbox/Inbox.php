<?php

namespace App\Services\Inbox;

use App\Mail\SupportReplyMail;
use App\Models\EmailLog;
use App\Models\SupportAttachment;
use App\Models\SupportContactAlias;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use App\Notifications\StaffAlerts;
use App\Services\Audit\AuditLogger;
use App\Settings\SettingsService;
use App\Support\UploadStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;

/**
 * The support inbox: conversations from the contact form and from email, staff replies sent by email
 * in the same thread, internal notes, status, assignment, merging, and finding the member behind an
 * address (their account email or an address staff linked).
 */
class Inbox
{
    /** A message from the same address within this many days joins its open conversation. */
    public const JOIN_DAYS = 30;

    public function __construct(private readonly AuditLogger $audit, private readonly SettingsService $settings) {}

    /** The address people write to and our replies come from. */
    public function address(): string
    {
        return mb_strtolower((string) ($this->settings->get('support.email') ?: config('mail.from.address')));
    }

    /** Where answers to a reply go: the support address with the conversation's token ("support+token@…"). */
    public function replyAddress(SupportConversation $conversation): string
    {
        [$local, $domain] = explode('@', $this->address(), 2) + [1 => ''];

        return $local.'+'.$conversation->token.'@'.$domain;
    }

    /** The member behind an address: their account email, or an address staff linked to them. */
    public function memberFor(string $email): ?User
    {
        $email = mb_strtolower(trim($email));

        return User::query()->where('email', $email)->first()
            ?? SupportContactAlias::query()->where('email', $email)->first()?->user;
    }

    /**
     * A message sent through the contact form: a new conversation.
     *
     * @param  array{name: string, email: string, topic: string, message: string}  $data
     */
    public function fromContactForm(array $data, ?User $user, bool $priority): SupportConversation
    {
        $conversation = DB::transaction(function () use ($data, $user, $priority) {
            $conversation = SupportConversation::query()->create([
                'subject' => Str::of($data['message'])->squish()->limit(70, '…')->toString(),
                'email' => $data['email'],
                'name' => $data['name'],
                // Only the signed-in member's own address links the conversation to their account; a typed
                // address is unproven, so it never attaches someone else's account (or a stranger to this one).
                'user_id' => $user && mb_strtolower($user->email) === mb_strtolower((string) $data['email']) ? $user->id : null,
                'topic' => $data['topic'],
                'channel' => 'form',
                'mailbox' => $this->address(),
                'status' => 'open',
                'is_priority' => $priority,
                'locale' => app()->getLocale(),
                'last_message_at' => now(),
            ]);
            $conversation->messages()->create(['direction' => 'in', 'from_email' => $conversation->email, 'from_name' => $data['name'], 'body_text' => $data['message']]);

            return $conversation;
        });
        StaffAlerts::send('staff_support_message', ['name' => $conversation->name, 'topic' => $conversation->topic], $this->url($conversation));

        return $conversation;
    }

    /**
     * Our reply, emailed to the person in the same thread (and kept in the conversation).
     *
     * @param  list<UploadedFile>  $files
     */
    public function reply(SupportConversation $conversation, User $staff, string $markdown, array $files = [], bool $resolve = false): SupportMessage
    {
        $previous = $conversation->messages()->whereIn('direction', ['in', 'out'])->whereNotNull('message_id')->pluck('message_id')->all();
        $lastIncoming = $conversation->messages()->where('direction', 'in')->latest('id')->first();
        [, $domain] = explode('@', $this->address(), 2) + [1 => 'localhost'];

        $message = $conversation->messages()->create([
            'direction' => 'out',
            'user_id' => $staff->id,
            'from_email' => $this->address(),
            'from_name' => $staff->name,
            'to' => [$conversation->email],
            'subject' => $conversation->replySubject(),
            'body_text' => $markdown,
            'body_html' => $this->html($markdown),
            'message_id' => 'support.'.$conversation->id.'.'.Str::lower(Str::random(16)).'@'.$domain,
            'in_reply_to' => $lastIncoming?->message_id,
            'references' => implode(' ', array_slice($previous, -10)) ?: null,
        ]);
        $this->store($message, $files);

        $sent = Mail::to($conversation->email, $conversation->name)->send(new SupportReplyMail($conversation, $message->load('attachments'), $this->replyAddress($conversation), $lastIncoming));
        $providerId = $sent?->getMessageId();
        if ($providerId) {
            $message->forceFill([
                'resend_id' => str_contains($providerId, '@') ? null : $providerId,
                'email_log_id' => EmailLog::query()->where('provider_id', $providerId)->value('id'),
            ])->save();
        }

        $conversation->forceFill([
            'status' => $resolve ? 'resolved' : 'waiting',
            'is_unread' => false,
            'last_message_at' => now(),
            'resolved_at' => $resolve ? now() : null,
            'resolved_by' => $resolve ? $staff->id : null,
            'assigned_to' => $conversation->assigned_to ?? $staff->id,
        ])->save();
        $this->audit->record('support.replied', $conversation, ['message' => $message->id, 'resolved' => $resolve]);

        return $message;
    }

    /**
     * A note only staff see.
     *
     * @param  list<UploadedFile>  $files
     */
    public function note(SupportConversation $conversation, User $staff, string $text, array $files = []): SupportMessage
    {
        $message = $conversation->messages()->create(['direction' => 'note', 'user_id' => $staff->id, 'from_name' => $staff->name, 'body_text' => $text]);
        $this->store($message, $files);

        return $message;
    }

    /**
     * Starts a conversation by email to anyone (we write first).
     *
     * @param  list<UploadedFile>  $files
     */
    public function compose(User $staff, string $email, ?string $name, string $subject, string $markdown, array $files = []): SupportConversation
    {
        $conversation = SupportConversation::query()->create([
            'subject' => $subject,
            'email' => $email,
            'name' => $name,
            'user_id' => $this->memberFor($email)?->id,
            'channel' => 'email',
            'mailbox' => $this->address(),
            'status' => 'waiting',
            'is_unread' => false,
            'assigned_to' => $staff->id,
            'locale' => app()->getLocale(),
            'last_message_at' => now(),
        ]);
        $this->reply($conversation, $staff, $markdown, $files);

        return $conversation;
    }

    public function setStatus(SupportConversation $conversation, User $staff, string $status): void
    {
        $resolved = $status === 'resolved';
        $conversation->forceFill(['status' => $status, 'is_unread' => false, 'resolved_at' => $resolved ? now() : null, 'resolved_by' => $resolved ? $staff->id : null])->save();
        $this->audit->record('support.status', $conversation, ['status' => $status]);
    }

    /** Moves every message of $source into $target (same person, two threads) and removes $source. */
    public function merge(SupportConversation $source, SupportConversation $target): void
    {
        DB::transaction(function () use ($source, $target) {
            SupportMessage::query()->where('conversation_id', $source->id)->update(['conversation_id' => $target->id]);
            $target->forceFill([
                'last_message_at' => max($target->last_message_at, $source->last_message_at),
                'is_unread' => $target->is_unread || $source->is_unread,
                'is_priority' => $target->is_priority || $source->is_priority,
                'user_id' => $target->user_id ?? $source->user_id,
            ])->save();
            $source->delete();
        });
        $this->audit->record('support.merged', $target, ['from' => $source->id, 'email' => $source->email]);
    }

    /** Links another address to a member: their conversations from it show under their account. */
    public function linkAddress(string $email, User $member, User $staff): void
    {
        $email = mb_strtolower(trim($email));
        SupportContactAlias::query()->updateOrCreate(['email' => $email], ['user_id' => $member->id, 'created_by' => $staff->id]);
        SupportConversation::query()->where('email', $email)->update(['user_id' => $member->id]);
        $this->audit->record('support.address_linked', $member, ['email' => $email]);
    }

    /** Our reply as email HTML: Markdown with any raw HTML escaped and unsafe links dropped. */
    public function html(string $markdown): string
    {
        $environment = new Environment(['html_input' => 'escape', 'allow_unsafe_links' => false]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);

        return (string) (new MarkdownConverter($environment))->convert($markdown);
    }

    public function url(SupportConversation $conversation): string
    {
        return route('admin.support.index', ['conversation' => $conversation->id]);
    }

    /** @param  list<UploadedFile>  $files */
    private function store(SupportMessage $message, array $files): void
    {
        foreach ($files as $file) {
            $path = 'support/'.$message->conversation_id.'/'.Str::random(24).'.'.($file->guessExtension() ?: 'bin');
            UploadStorage::disk()->put($path, $file->getContent());
            $message->attachments()->create(['filename' => mb_substr($file->getClientOriginalName(), 0, 200), 'content_type' => $file->getMimeType() ?: 'application/octet-stream', 'size' => $file->getSize(), 'path' => $path]);
        }
    }

    /** Keeps a received file (used by the incoming-email job). */
    public function keepFile(SupportMessage $message, string $filename, string $contentType, string $bytes): ?SupportAttachment
    {
        if (strlen($bytes) > SupportAttachment::MAX_BYTES) {
            return null;
        }
        $extension = Str::lower(pathinfo($filename, PATHINFO_EXTENSION));
        $path = 'support/'.$message->conversation_id.'/'.Str::random(24).(preg_match('/^[a-z0-9]{1,8}$/', $extension) ? '.'.$extension : '');
        UploadStorage::disk()->put($path, $bytes);

        return $message->attachments()->create(['filename' => mb_substr($filename ?: 'file', 0, 200), 'content_type' => mb_substr($contentType ?: 'application/octet-stream', 0, 120), 'size' => strlen($bytes), 'path' => $path]);
    }
}
