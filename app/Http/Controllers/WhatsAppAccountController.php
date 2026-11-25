<?php

namespace App\Http\Controllers;

use App\Services\Chats\ChatChannels;
use App\Services\WhatsApp\WhatsAppLinks;
use App\Services\WhatsApp\YCloudClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Account → Notifications → WhatsApp: a one-time code to send from the member's WhatsApp (the
 * link opens WhatsApp with it typed), or disconnect (ADR-016).
 */
class WhatsAppAccountController extends Controller
{
    public function link(Request $request, WhatsAppLinks $links, ChatChannels $channels, YCloudClient $ycloud): RedirectResponse
    {
        abort_unless($channels->on('whatsapp', 'linking') && $ycloud->configured(), 404);
        $code = $links->code($request->user());

        return redirect()->to(route('notifications.settings').'#whatsapp')
            ->with('whatsapp_code', $code)->with('whatsapp_url', $links->startUrl($code));
    }

    public function unlink(Request $request, WhatsAppLinks $links): RedirectResponse
    {
        $links->unlink($request->user());

        return redirect()->route('notifications.settings')->with('status', 'whatsapp-unlinked');
    }
}
