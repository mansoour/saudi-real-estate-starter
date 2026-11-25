<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PromoCode;
use App\Models\TelegramBroadcast;
use App\Models\TelegramChat;
use App\Models\TelegramPost;
use App\Services\Audit\AuditLogger;
use App\Services\Telegram\TelegramAnnouncer;
use App\Services\Telegram\TelegramBroadcaster;
use App\Services\Telegram\TelegramPostQueue;
use App\Services\Telegram\TelegramTemplates;
use App\Settings\SettingsRegistry;
use App\Settings\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Admin → Telegram: the wording of automatic posts, messages written by hand (now or at a set
 * time), and the log of every post, where posts waiting for approval are approved or
 * rejected and failed ones sent again. A promo code can be announced from here too.
 */
class TelegramMessageController extends Controller
{
    /** What staff can do with a post: send it now, send it (approve, or again), put it back to wait for approval, or reject or cancel it. */
    private const DECISIONS = ['now', 'send', 'awaiting', 'reject'];

    public function __construct(private readonly TelegramTemplates $templates, private readonly AuditLogger $audit) {}

    public function templates(): View
    {
        $events = array_keys(TelegramTemplates::PLACEHOLDERS);

        return view('admin.telegram.templates', [
            'events' => $events,
            'overrides' => $this->templates->overrides(),
            'defaults' => collect($events)->mapWithKeys(fn (string $event) => [$event => collect(['ar', 'en'])->mapWithKeys(fn (string $locale) => [$locale => [
                'text' => (string) __("telegram.templates.{$event}.text", [], $locale),
                'button' => (string) __("telegram.templates.{$event}.button", [], $locale),
            ]])->all()])->all(),
        ]);
    }

    public function updateTemplates(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (array_keys(TelegramTemplates::PLACEHOLDERS) as $event) {
            foreach (['ar', 'en'] as $locale) {
                $rules["templates.{$event}.{$locale}.text"] = ['nullable', 'string', 'max:3500'];
                $rules["templates.{$event}.{$locale}.button"] = ['nullable', 'string', 'max:64'];
            }
        }
        $this->templates->save($request->validate($rules)['templates'] ?? [], $request->user());

        return back()->with('status', 'templates-saved');
    }

    public function broadcasts(): View
    {
        return view('admin.telegram.broadcasts', [
            'chats' => TelegramChat::query()->deliverable()->with('bot')->orderBy('title')->get(),
            'broadcasts' => TelegramBroadcast::query()->withCount([
                'posts as sent_count' => fn ($q) => $q->where('status', TelegramPost::SENT),
                'posts as failed_count' => fn ($q) => $q->where('status', TelegramPost::FAILED),
            ])->latest('id')->limit(30)->get(),
        ]);
    }

    public function storeBroadcast(Request $request, TelegramBroadcaster $broadcaster): RedirectResponse
    {
        $data = $request->validate([
            'text_ar' => ['nullable', 'required_without:text_en', 'string', 'max:3500'],
            'text_en' => ['nullable', 'string', 'max:3500'],
            'button_url' => ['nullable', 'url:https', 'max:500'],
            'button_label_ar' => ['nullable', 'required_with:button_url', 'string', 'max:64'],
            'button_label_en' => ['nullable', 'string', 'max:64'],
            'chat_ids' => ['required', 'array', 'min:1'],
            'chat_ids.*' => ['integer', Rule::exists('telegram_chats', 'id')->where('status', TelegramChat::APPROVED)],
            'send_at' => ['nullable', 'date'],
        ]);

        $sendAt = filled($data['send_at'] ?? null) ? Carbon::parse($data['send_at'], config('saas.business_timezone'))->utc() : now();
        $broadcast = TelegramBroadcast::query()->create([
            ...collect($data)->except(['send_at', 'chat_ids'])->all(),
            'chat_ids' => array_map('intval', $data['chat_ids']),
            'send_at' => $sendAt,
            'status' => TelegramBroadcast::SCHEDULED,
            'created_by' => $request->user()->id,
        ]);
        $this->audit->record('telegram.broadcast_created', $broadcast, ['chats' => count($broadcast->chat_ids), 'send_at' => $sendAt->toIso8601String()]);

        if ($sendAt->isPast() || $sendAt->isCurrentMinute()) {
            $broadcaster->send($broadcast);

            return back()->with('status', 'broadcast-sent');
        }

        return back()->with('status', 'broadcast-scheduled');
    }

    /** A scheduled message staff no longer want sent. */
    public function destroyBroadcast(TelegramBroadcast $broadcast): RedirectResponse
    {
        abort_unless($broadcast->status === TelegramBroadcast::SCHEDULED, 404);
        $this->audit->record('telegram.broadcast_cancelled', $broadcast);
        $broadcast->delete();

        return back()->with('status', 'broadcast-cancelled');
    }

    public function posts(Request $request, SettingsRegistry $registry, SettingsService $settings): View
    {
        $status = in_array($request->query('status'), TelegramPost::STATUSES, true) ? $request->query('status') : null;

        return view('admin.telegram.posts', [
            'status' => $status,
            'chats' => TelegramChat::query()->deliverable()->orderBy('title')->get(),
            'definitions' => $registry->grouped()['telegram_posts'],
            'icons' => ['telegram_posts' => 'timer'],
            'values' => $settings->values(),
            'counts' => TelegramPost::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all(),
            'posts' => TelegramPost::query()->with('chat.bot')->when($status, fn ($q) => $q->where('status', $status))
                // Coming next first, then the latest.
                ->orderByRaw('case when status = ? then 0 else 1 end', [TelegramPost::SCHEDULED])->orderBy('scheduled_at')->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    /**
     * Approve (sent in the chat's next free slot), reject, send again a failed post, or cancel a
     * scheduled one.
     */
    public function decide(Request $request, TelegramPost $post, TelegramPostQueue $queue): RedirectResponse
    {
        $decision = $request->validate(['decision' => ['required', Rule::in(self::DECISIONS)]])['decision'];
        abort_unless($this->apply($post, $decision, $request->user()->id, $queue), 404);

        return back()->with('status', $decision === 'reject' ? 'post-rejected' : 'post-queued');
    }

    /**
     * A post changed by staff (any but one being sent): its text in Telegram's formatting (only <b>,
     * <i>, <u>, <s>, <code>, <pre> and https links are kept; **bold** works too), its button, and a time
     * (Riyadh) that schedules it, again for one already sent or rejected.
     */
    public function updatePost(Request $request, TelegramPost $post): RedirectResponse
    {
        abort_if($post->status === TelegramPost::QUEUED, 404);
        $data = $request->validate([
            'text' => ['required', 'string', 'max:4000'],
            'button_label' => ['nullable', 'required_with:button_url', 'string', 'max:80'],
            'button_url' => ['nullable', 'required_with:button_label', 'url:https', 'max:500'],
            'scheduled_at' => [Rule::requiredIf($post->status === TelegramPost::SCHEDULED), 'nullable', 'date_format:Y-m-d\TH:i', 'after:now'],
        ]);
        $text = self::telegramHtml($data['text']);
        if ($post->image_path && mb_strlen(strip_tags($text)) > 1000) {
            return back()->withErrors(['text' => __('telegram.admin.posts.manual.caption_too_long')]);
        }

        $post->update([
            'text' => $text, 'button_label' => $data['button_label'] ?? null, 'button_url' => $data['button_url'] ?? null,
            'decided_by' => $request->user()->id,
        ] + (filled($data['scheduled_at'] ?? null) ? ['status' => TelegramPost::SCHEDULED, 'error' => null, 'scheduled_at' => Carbon::createFromFormat('Y-m-d\TH:i', $data['scheduled_at'], config('saas.business_timezone'))->utc()] : []));
        $this->audit->record('telegram.post_edited', $post);

        return back()->with('status', 'post-edited');
    }

    /** Text in Telegram's formatting, keeping only the tags Telegram allows and https links. */
    public static function telegramHtml(string $text): string
    {
        $text = preg_replace('/\*\*(.+?)\*\*/su', '<b>$1</b>', trim($text)) ?? '';
        $text = strip_tags($text, '<b><strong><i><em><u><s><code><pre><a>');
        // Links: https only, and nothing but their address.
        $text = preg_replace_callback('/<a\b[^>]*>/iu', fn (array $m) => preg_match('/href\s*=\s*"(https:\/\/[^"<>\s]+)"/iu', $m[0], $href) ? '<a href="'.$href[1].'">' : '<a>', $text) ?? '';

        return str_replace('<a>', '', preg_replace('/<a>(.*?)<\/a>/su', '$1', $text) ?? '');
    }

    /** The same decision for several posts at once; those it does not apply to are left as they are. */
    public function bulkPosts(Request $request, TelegramPostQueue $queue): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(self::DECISIONS)],
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer'],
        ]);
        $done = TelegramPost::query()->with('chat')->whereKey($data['ids'])->get()
            ->filter(fn (TelegramPost $post) => $this->apply($post, $data['decision'], $request->user()->id, $queue))->count();

        return back()->with('status', 'posts-updated')->with('telegram_count', $done);
    }

    /**
     * Send now (at once), send (approve: in the chat's next free slot; a failed one again) or reject
     * (a post waiting for approval, or cancel a scheduled one). False when it does not apply.
     */
    private function apply(TelegramPost $post, string $decision, int $staffId, TelegramPostQueue $queue): bool
    {
        // A sent or rejected post can go out again (a new message on Telegram) or wait for approval again.
        $allowed = match ($decision) {
            'now' => [TelegramPost::AWAITING, TelegramPost::FAILED, TelegramPost::SCHEDULED, TelegramPost::REJECTED, TelegramPost::SENT],
            'send' => [TelegramPost::AWAITING, TelegramPost::FAILED, TelegramPost::REJECTED, TelegramPost::SENT],
            'awaiting' => [TelegramPost::SCHEDULED, TelegramPost::FAILED, TelegramPost::REJECTED, TelegramPost::SENT],
            default => [TelegramPost::AWAITING, TelegramPost::SCHEDULED],
        };
        if (! in_array($post->status, $allowed, true)) {
            return false;
        }

        $post->update(['decided_by' => $staffId, 'error' => null] + match ($decision) {
            'reject' => ['status' => TelegramPost::REJECTED, 'scheduled_at' => null],
            'awaiting' => ['status' => TelegramPost::AWAITING, 'scheduled_at' => null],
            default => [],
        });
        if (in_array($decision, ['now', 'send'], true)) {
            $queue->place($post, $decision === 'now' ? now() : null);
        }
        $this->audit->record('telegram.post_'.(['reject' => 'rejected', 'awaiting' => 'awaiting'][$decision] ?? 'sent'), $post);

        return true;
    }

    /**
     * A post written by staff for the channels and groups chosen: sent now, in each chat's next free
     * slot, or at a time chosen (Riyadh). Text as written (escaped; **bold** stays bold), with an
     * optional button and picture.
     */
    public function storePost(Request $request, TelegramPostQueue $queue): RedirectResponse
    {
        $data = $request->validate([
            'chats' => ['required', 'array', 'min:1'],
            'chats.*' => ['integer', Rule::exists('telegram_chats', 'id')->where('status', TelegramChat::APPROVED)],
            'text' => ['required', 'string', 'max:3500'],
            'button_label' => ['nullable', 'required_with:button_url', 'string', 'max:40'],
            'button_url' => ['nullable', 'required_with:button_label', 'url:https', 'max:500'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'when' => ['required', Rule::in(['now', 'slot', 'at'])],
            'at' => ['nullable', 'required_if:when,at', 'date_format:Y-m-d\TH:i'],
        ]);
        if ($request->hasFile('image') && mb_strlen($data['text']) > 1000) {
            return back()->withInput()->withErrors(['text' => __('telegram.admin.posts.manual.caption_too_long')]);
        }
        $image = $request->file('image')?->store('telegram/manual', 'media');
        $text = preg_replace('/\*\*(.+?)\*\*/su', '<b>$1</b>', e(trim($data['text'])));
        $at = match ($data['when']) {
            'at' => Carbon::createFromFormat('Y-m-d\TH:i', $data['at'], config('saas.business_timezone'))->utc(),
            'now' => now(),
            default => null,
        };

        $chats = TelegramChat::query()->deliverable()->whereKey($data['chats'])->get();
        foreach ($chats as $chat) {
            $post = TelegramPost::query()->create([
                'telegram_chat_id' => $chat->id, 'event' => 'manual', 'dedupe_key' => 'manual:'.Str::uuid(),
                'text' => $text, 'button_label' => $data['button_label'] ?? null, 'button_url' => $data['button_url'] ?? null,
                'image_path' => $image, 'status' => TelegramPost::QUEUED, 'decided_by' => $request->user()->id,
            ]);
            $queue->place($post->setRelation('chat', $chat), $at);
        }
        $this->audit->record('telegram.post_written', metadata: ['chats' => $chats->count(), 'when' => $data['when']]);

        return redirect()->route('admin.telegram.posts')->with('status', 'post-written');
    }

    /** Admin → Promo codes: announce this code in the channels that receive promotions. */
    public function promotion(Request $request, PromoCode $promoCode, TelegramAnnouncer $announcer): RedirectResponse
    {
        $count = $announcer->announce('promotion', $promoCode);
        $this->audit->record('telegram.promotion_announced', $promoCode, ['posts' => $count]);

        return back()->with('status', $count > 0 ? 'telegram-announced' : 'telegram-nothing')->with('telegram_count', $count);
    }
}
