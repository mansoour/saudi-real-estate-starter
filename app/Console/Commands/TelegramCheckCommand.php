<?php

namespace App\Console\Commands;

use App\Models\ChatContact;
use App\Models\User;
use App\Notifications\Channels\TelegramChannel;
use App\Notifications\NotificationCatalog;
use App\Notifications\StaffAlertSettings;
use App\Services\Chats\ChatChannels;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('saas:telegram-check {email : the member or staff member} {type=staff_daily_report : the notification type}')]
#[Description('Why a notification does or does not reach someone on Telegram: each condition, then the last failed sends')]
class TelegramCheckCommand extends Command
{
    /** Each condition with ✓ or ✗ and what to do; nothing is sent or changed. */
    public function handle(StaffAlertSettings $staff, ChatChannels $channels): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();
        $type = (string) $this->argument('type');
        if (! $user || ! isset(NotificationCatalog::TYPES[$type])) {
            $this->error(! $user ? 'No account with this email.' : 'Unknown notification type.');

            return self::FAILURE;
        }

        $bot = NotificationCatalog::telegramBot($type);
        $contact = $bot ? ChatContact::query()->onTelegram($bot)->where('user_id', $user->id)->latest('linked_at')->first() : null;
        $setting = NotificationCatalog::isStaffAlert($type) ? $staff->for($type) : null;
        $preference = NotificationCatalog::preferences($user)[$type] ?? [];

        $checks = [
            ['Telegram notifications are on (Chats → Channels)', $channels->on(ChatContact::TELEGRAM, 'notifications')],
            ['A bot sends this type: '.($bot ? '@'.$bot->username : 'none (add an active bot in Telegram → Bots)'), $bot !== null],
            ['The account is linked to that bot', $contact !== null],
            ['They have not stopped the bot', $contact !== null && $contact->blocked_at === null && $contact->muted_at === null],
        ];
        if ($setting) {
            $checks[] = ['The staff alert is on (Staff alerts)', $setting['enabled']];
            $checks[] = ['One of their roles receives it: '.implode(', ', $setting['roles']), $staff->receives($user, $type)];
        }
        $checks[] = ['Telegram is ticked for it in their notification settings', (bool) ($preference['telegram'] ?? false)];
        $checks[] = ['So it goes to Telegram', in_array(TelegramChannel::class, NotificationCatalog::channels($user, $type), true)];

        foreach ($checks as [$label, $ok]) {
            $this->line(($ok ? '<info>✓</info> ' : '<error>✗</error> ').$label);
        }

        $failed = DB::table('failed_jobs')->where('payload', 'like', '%MemberNotification%')->latest('failed_at')->limit(3)->get(['failed_at', 'exception']);
        $this->newLine();
        $this->line($failed->isEmpty() ? 'No failed notification sends.' : 'Last failed notification sends:');
        foreach ($failed as $job) {
            $this->line('  '.$job->failed_at.' · '.mb_substr(strtok((string) $job->exception, "\n"), 0, 200));
        }

        return self::SUCCESS;
    }
}
