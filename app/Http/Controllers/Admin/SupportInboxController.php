<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\SupportAttachment;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\SupportSavedReply;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Inbox\Inbox;
use App\Support\UploadStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/**
 * The support inbox: conversations from the contact form and from email, read and answered here.
 * Replies go out by email in the same thread; notes stay with staff.
 */
class SupportInboxController extends Controller
{
    public const BOXES = ['open', 'waiting', 'resolved', 'mine', 'unassigned', 'spam', 'all'];

    private const FILES = ['files' => ['nullable', 'array', 'max:5'], 'files.*' => ['file', 'max:10240']];

    public function __construct(private readonly Inbox $inbox, private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $box = in_array($request->query('box'), self::BOXES, true) ? (string) $request->query('box') : 'open';
        $topic = in_array($request->query('topic'), SupportConversation::TOPICS, true) ? (string) $request->query('topic') : null;
        $channel = in_array($request->query('channel'), ['form', 'email'], true) ? (string) $request->query('channel') : null;
        $search = trim((string) $request->query('search', ''));
        $like = '%'.addcslashes($search, '%_\\').'%';
        $user = $request->user();

        $conversations = SupportConversation::query()
            ->with(['latestMessage', 'assignee:id,name', 'user:id,name'])
            ->tap(fn (Builder $query) => $this->box($query, $box, $user))
            ->when($topic, fn ($q) => $q->where('topic', $topic))
            ->when($channel, fn ($q) => $q->where('channel', $channel))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('subject', 'like', $like)->orWhere('email', 'like', $like)->orWhere('name', 'like', $like)
                ->orWhereHas('messages', fn ($m) => $m->where('body_text', 'like', $like))))
            ->when($box === 'open', fn ($q) => $q->orderByDesc('is_priority'))
            ->orderByDesc('last_message_at')
            ->paginate(30)
            ->withQueryString();

        $selected = $request->integer('conversation')
            ? SupportConversation::query()->find($request->integer('conversation'))
            : ($request->boolean('compose') ? null : $conversations->first());
        if ($selected) {
            $selected->load(['messages.attachments', 'messages.author:id,name', 'messages.emailLog', 'user.memberProfile', 'assignee:id,name', 'resolver:id,name']);
            if ($selected->is_unread) {
                $selected->forceFill(['is_unread' => false])->saveQuietly();
            }
        }

        $base = SupportConversation::query()->where('is_spam', false);

        return view('admin.support.index', [
            'conversations' => $conversations,
            'selected' => $selected,
            'compose' => $request->boolean('compose'),
            'box' => $box,
            'topic' => $topic,
            'channel' => $channel,
            'search' => $search,
            'counts' => [
                'open' => (clone $base)->where('status', 'open')->count(),
                'waiting' => (clone $base)->where('status', 'waiting')->count(),
                'resolved' => (clone $base)->where('status', 'resolved')->count(),
                'mine' => (clone $base)->where('assigned_to', $user->id)->where('status', '!=', 'resolved')->count(),
                'unassigned' => (clone $base)->whereNull('assigned_to')->where('status', 'open')->count(),
                'spam' => SupportConversation::query()->where('is_spam', true)->count(),
                'unread' => (clone $base)->where('is_unread', true)->count(),
            ],
            'history' => $selected ? SupportConversation::query()->whereKeyNot($selected->id)
                ->where(fn ($q) => $q->where('email', $selected->email)->when($selected->user_id, fn ($w) => $w->orWhere('user_id', $selected->user_id)))
                ->latest('last_message_at')->limit(10)->get() : collect(),
            'staff' => User::query()->permission(Permission::SupportAccess->value)->orderBy('name')->get(['id', 'name']),
            'savedReplies' => SupportSavedReply::query()->orderBy('title')->get(),
            'address' => $this->inbox->address(),
        ]);
    }

    public function reply(Request $request, SupportConversation $conversation): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:20000'], 'resolve' => ['boolean'], ...self::FILES]);

        try {
            $this->inbox->reply($conversation, $request->user(), $data['body'], $request->file('files', []), $request->boolean('resolve'));
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withInput()->with('status', 'reply-failed');
        }

        return redirect()->to($this->inbox->url($conversation))->with('status', $request->boolean('resolve') ? 'replied-resolved' : 'replied');
    }

    public function note(Request $request, SupportConversation $conversation): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:20000'], ...self::FILES]);
        $this->inbox->note($conversation, $request->user(), $data['body'], $request->file('files', []));

        return redirect()->to($this->inbox->url($conversation))->with('status', 'noted');
    }

    public function compose(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:190'],
            'name' => ['nullable', 'string', 'max:120'],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:20000'],
            ...self::FILES,
        ]);

        try {
            $conversation = $this->inbox->compose($request->user(), $data['email'], $data['name'] ?? null, $data['subject'], $data['body'], $request->file('files', []));
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withInput()->with('status', 'reply-failed');
        }

        return redirect()->to($this->inbox->url($conversation))->with('status', 'replied');
    }

    public function status(Request $request, SupportConversation $conversation): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(SupportConversation::STATUSES)]]);
        $this->inbox->setStatus($conversation, $request->user(), $data['status']);

        return redirect()->to($this->inbox->url($conversation))->with('status', 'status-'.$data['status']);
    }

    public function assign(Request $request, SupportConversation $conversation): RedirectResponse
    {
        $data = $request->validate(['assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')]]);
        $conversation->forceFill(['assigned_to' => $data['assigned_to'] ?? null])->save();
        $this->audit->record('support.assigned', $conversation, ['to' => $data['assigned_to'] ?? null]);

        return redirect()->to($this->inbox->url($conversation))->with('status', 'assigned');
    }

    public function spam(SupportConversation $conversation): RedirectResponse
    {
        $conversation->forceFill(['is_spam' => ! $conversation->is_spam])->save();
        $this->audit->record('support.spam', $conversation, ['spam' => $conversation->is_spam]);

        return redirect()->to($this->inbox->url($conversation))->with('status', $conversation->is_spam ? 'marked-spam' : 'not-spam');
    }

    public function merge(Request $request, SupportConversation $conversation): RedirectResponse
    {
        $data = $request->validate(['into' => ['required', 'integer', Rule::exists('support_conversations', 'id'), Rule::notIn([$conversation->id])]]);
        $target = SupportConversation::query()->findOrFail($data['into']);
        $this->inbox->merge($conversation, $target);

        return redirect()->to($this->inbox->url($target))->with('status', 'merged');
    }

    public function link(Request $request, SupportConversation $conversation): RedirectResponse
    {
        $data = $request->validate(['member_email' => ['required', 'email', Rule::exists('users', 'email')]]);
        $this->inbox->linkAddress($conversation->email, User::query()->where('email', $data['member_email'])->firstOrFail(), $request->user());

        return redirect()->to($this->inbox->url($conversation))->with('status', 'linked');
    }

    /** A file from a message: pictures open in the browser, everything else downloads. */
    public function attachment(SupportAttachment $attachment): BaseResponse
    {
        $disk = UploadStorage::disk();
        abort_unless($disk->exists($attachment->path), 404);
        $disposition = $attachment->isImage() ? 'inline' : 'attachment';

        if (app(UploadStorage::class)->usesR2()) {
            return redirect()->away($disk->temporaryUrl($attachment->path, now()->addMinutes(10), [
                'ResponseContentType' => $attachment->isImage() ? $attachment->content_type : 'application/octet-stream',
                'ResponseContentDisposition' => $disposition.'; filename="'.addcslashes($attachment->filename, '"\\').'"',
            ]));
        }

        return $disk->response($attachment->path, $attachment->filename, [
            'Content-Type' => $attachment->isImage() ? $attachment->content_type : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
        ], $disposition);
    }

    /**
     * A received email's own design, for the frame in the conversation: sandboxed, no scripts, and no
     * remote pictures (which can tell the sender it was read) unless staff ask for them.
     */
    public function html(Request $request, SupportMessage $message): Response
    {
        abort_unless($message->direction === 'in' && $message->body_html, 404);
        $images = $request->boolean('images') ? 'https: data: cid:' : 'data: cid:';

        return response('<!DOCTYPE html><html><head><meta charset="utf-8"><base target="_blank"><style>body{font-family:Arial,sans-serif;font-size:14px;line-height:1.6;color:#1f2d27;margin:12px;word-wrap:break-word}img{max-width:100%;height:auto}</style></head><body>'.$message->body_html.'</body></html>', 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Content-Security-Policy' => "sandbox allow-popups allow-popups-to-escape-sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src {$images}; font-src data:",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function saveReply(Request $request): RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:120'], 'body' => ['required', 'string', 'max:5000']]);
        SupportSavedReply::query()->create([...$data, 'created_by' => $request->user()->id]);

        return back()->with('status', 'saved-reply');
    }

    public function deleteReply(SupportSavedReply $reply): RedirectResponse
    {
        $reply->delete();

        return back()->with('status', 'saved-reply-deleted');
    }

    private function box(Builder $query, string $box, User $user): void
    {
        match ($box) {
            'spam' => $query->where('is_spam', true),
            'all' => $query->where('is_spam', false),
            'mine' => $query->where('is_spam', false)->where('assigned_to', $user->id)->where('status', '!=', 'resolved'),
            'unassigned' => $query->where('is_spam', false)->whereNull('assigned_to')->where('status', 'open'),
            default => $query->where('is_spam', false)->where('status', $box),
        };
    }
}
