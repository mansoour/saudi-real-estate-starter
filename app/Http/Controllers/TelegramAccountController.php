<?php

namespace App\Http\Controllers;

use App\Models\TelegramBot;
use App\Services\Chats\ChatChannels;
use App\Services\Telegram\TelegramLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Account → Notifications → Telegram: connect the member's Telegram through a one-time link
 * that opens the members bot, or disconnect it (ADR-015).
 */
class TelegramAccountController extends Controller
{
    /**
     * Opens the members bot with a one-time code (ten minutes) for this account: pressing Start there
     * links it. The website's button and the bot's own «link my account» button both come here.
     */
    public function link(Request $request, TelegramLinks $links, ChatChannels $channels): RedirectResponse
    {
        $bot = TelegramBot::forMembers();
        abort_unless($bot && $channels->on('telegram', 'linking'), 404);

        return redirect()->away($links->startUrl($request->user(), $bot));
    }

    public function unlink(Request $request, TelegramLinks $links): RedirectResponse
    {
        $links->unlink($request->user());

        return redirect()->route('notifications.settings')->with('status', 'telegram-unlinked');
    }
}
