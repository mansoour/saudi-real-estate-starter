<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TelegramBot;
use App\Models\TelegramChat;
use App\Services\Audit\AuditLogger;
use App\Services\Telegram\TelegramClient;
use App\Services\Telegram\TelegramCommandMenu;
use App\Services\Telegram\TelegramError;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Telegram → Bots: add a bot with its @BotFather token (checked with Telegram and
 * stored encrypted), switch it on or off, register its webhook again, or remove it.
 */
class TelegramBotController extends Controller
{
    public function __construct(private readonly TelegramClient $telegram, private readonly AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.telegram.bots', [
            'bots' => TelegramBot::query()->withCount([
                'chats as approved_chats_count' => fn ($q) => $q->where('status', TelegramChat::APPROVED),
                'chats as pending_chats_count' => fn ($q) => $q->where('status', TelegramChat::PENDING),
                'users' => fn ($q) => $q->whereNull('blocked_at'),
                'users as linked_users_count' => fn ($q) => $q->whereNull('blocked_at')->whereNotNull('user_id'),
            ])->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'token' => ['required', 'string', 'max:100', 'regex:/^\d+:[A-Za-z0-9_-]{30,}$/'],
        ]);

        try {
            $me = $this->telegram->getMe($data['token']);
        } catch (TelegramError $error) {
            throw ValidationException::withMessages(['token' => __('telegram.admin.bots.token_refused', ['reason' => $error->getMessage()])]);
        }
        if (TelegramBot::query()->where('telegram_id', (int) $me['id'])->exists()) {
            throw ValidationException::withMessages(['token' => __('telegram.admin.bots.already_added', ['username' => $me['username'] ?? ''])]);
        }

        $bot = TelegramBot::query()->create([
            'name' => $data['name'], 'token' => $data['token'], 'telegram_id' => (int) $me['id'], 'username' => $me['username'] ?? null, 'created_by' => $request->user()->id,
            // The first bot serves members until staff choose another.
            'serves_members' => ! TelegramBot::query()->where('serves_members', true)->exists(),
        ]);
        $this->registerWebhook($bot);
        $this->audit->record('telegram.bot_added', $bot, ['username' => $bot->username]);

        return redirect()->route('admin.telegram.bots')->with('status', $bot->last_error ? 'bot-added-webhook-failed' : 'bot-added');
    }

    public function update(Request $request, TelegramBot $bot): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'is_active' => ['boolean'], 'serves_members' => ['boolean']]);
        // One bot serves members (account links and notifications): choosing it frees the others.
        if ($request->boolean('serves_members')) {
            TelegramBot::query()->whereKeyNot($bot->id)->update(['serves_members' => false]);
        }
        $bot->update(['name' => $data['name'], 'is_active' => $request->boolean('is_active'), 'serves_members' => $request->boolean('serves_members')]);
        if ($bot->wasChanged('is_active') && $bot->is_active) {
            $this->registerWebhook($bot);
        }
        $this->audit->record('telegram.bot_updated', $bot, ['fields' => array_keys($bot->getChanges())]);

        return back()->with('status', 'bot-saved');
    }

    /** Tells Telegram the bot's address again (after a domain change, or when it failed). */
    public function webhook(TelegramBot $bot): RedirectResponse
    {
        $this->registerWebhook($bot);

        return back()->with('status', $bot->last_error ? 'webhook-failed' : 'webhook-set');
    }

    public function destroy(TelegramBot $bot): RedirectResponse
    {
        try {
            $this->telegram->deleteWebhook($bot);
        } catch (TelegramError) {
            // A revoked token cannot remove its webhook; Telegram stops calling it anyway.
        }
        $this->audit->record('telegram.bot_removed', $bot, ['username' => $bot->username]);
        $bot->delete();

        return redirect()->route('admin.telegram.bots')->with('status', 'bot-removed');
    }

    private function registerWebhook(TelegramBot $bot): void
    {
        try {
            $this->telegram->setWebhook($bot);
            app(TelegramCommandMenu::class)->publish($bot);
            $bot->update(['webhook_set_at' => now(), 'last_error' => null]);
        } catch (TelegramError $error) {
            $bot->update(['last_error' => $error->getMessage()]);
        }
    }
}
