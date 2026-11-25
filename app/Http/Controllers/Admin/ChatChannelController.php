<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatContact;
use App\Models\TelegramBot;
use App\Services\Chats\ChatChannels;
use App\Services\WhatsApp\YCloudClient;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Admin → Chats → Channels: Telegram and WhatsApp on or off, and what each does (ADR-016).
 */
class ChatChannelController extends Controller
{
    public function edit(ChatChannels $channels): View
    {
        return view('admin.chats.channels', [
            'channels' => $channels->all(),
            'contacts' => ChatContact::query()->selectRaw('channel, count(*) as total')->groupBy('channel')->pluck('total', 'channel')->all(),
            'bots' => TelegramBot::query()->where('is_active', true)->count(),
            'values' => collect(ChatChannels::VALUES)->map(fn (array $values, string $channel) => collect($values)->map(fn ($default, string $name) => $channels->value($channel, $name))->all())->all(),
            'whatsappReady' => app(YCloudClient::class)->configured(),
        ]);
    }

    public function update(Request $request, ChatChannels $channels): RedirectResponse
    {
        $request->validate([
            'channels' => ['array'],
            'channels.*' => ['array'],
            'channels.whatsapp.number' => ['nullable', 'string', 'regex:/^\+?[0-9]{8,15}$/'],
            'channels.whatsapp.template' => ['nullable', 'string', 'max:512', 'regex:/^[a-z0-9_]+$/'],
            'channels.whatsapp.template_language' => ['nullable', 'string', 'max:10', 'regex:/^[a-z]{2}(_[A-Z]{2})?$/'],
        ]);
        $channels->save((array) $request->input('channels', []), $request->user());

        return back()->with('status', 'channels-saved');
    }
}
