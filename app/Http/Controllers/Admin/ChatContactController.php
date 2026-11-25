<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatContact;
use App\Models\TelegramBot;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Admin → Chats → Contacts: everyone who wrote on a chat channel (Telegram, WhatsApp), how many
 * are active, linked to an account or have stopped answering, with their phone number when the
 * channel gives it; each person's chat opens in the inbox (ADR-016).
 */
class ChatContactController extends Controller
{
    public const FILTERS = ['active', 'linked', 'unlinked', 'blocked'];

    public function index(Request $request): View
    {
        $filter = in_array($request->query('filter'), self::FILTERS, true) ? $request->query('filter') : null;
        $botId = $request->integer('bot') ?: null;
        $channel = in_array($request->query('channel'), ChatContact::CHANNELS, true) ? $request->query('channel') : null;
        $search = trim((string) $request->query('q', ''));

        $base = ChatContact::query()->when($channel, fn (Builder $q) => $q->where('channel', $channel))
            ->when($botId, fn (Builder $q) => $q->where('telegram_bot_id', $botId));

        return view('admin.chats.contacts', [
            'bots' => TelegramBot::query()->orderBy('name')->get(['id', 'name']),
            'botId' => $botId,
            'channel' => $channel,
            'filter' => $filter,
            'search' => $search,
            'counts' => [
                'all' => (clone $base)->count(),
                'active' => (clone $base)->whereNull('blocked_at')->count(),
                'linked' => (clone $base)->whereNull('blocked_at')->whereNotNull('user_id')->count(),
                'unlinked' => (clone $base)->whereNull('blocked_at')->whereNull('user_id')->count(),
                'blocked' => (clone $base)->whereNotNull('blocked_at')->count(),
            ],
            'people' => (clone $base)->with(['bot:id,name', 'user:id,name,email'])->withCount('messages')
                ->when($filter === 'active', fn (Builder $q) => $q->whereNull('blocked_at'))
                ->when($filter === 'linked', fn (Builder $q) => $q->whereNull('blocked_at')->whereNotNull('user_id'))
                ->when($filter === 'unlinked', fn (Builder $q) => $q->whereNull('blocked_at')->whereNull('user_id'))
                ->when($filter === 'blocked', fn (Builder $q) => $q->whereNotNull('blocked_at'))
                ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('username', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhereHas('user', fn (Builder $u) => $u->where('email', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))))
                ->latest('last_seen_at')->paginate(30)->withQueryString(),
        ]);
    }
}
