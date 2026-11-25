<?php

namespace App\Http\Controllers;

use App\Jobs\ReceiveSupportEmail;
use App\Models\EmailLog;
use App\Notifications\StaffAlerts;
use App\Settings\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * Resend's events: delivery of what we send (delivered, bounced, complained…) and emails received for
 * the support inbox (email.received). Requests are signed the
 * Svix way: HMAC-SHA256 of "id.timestamp.body" with the endpoint's secret
 * (entered under Integrations, "whsec_…"); unsigned, wrongly signed or stale requests are refused.
 */
class ResendWebhookController extends Controller
{
    /** Signed requests older or newer than this are refused (replays). */
    private const TOLERANCE_SECONDS = 300;

    /** Resend event type => log status. */
    private const STATUSES = [
        'email.sent' => 'sent',
        'email.delivered' => 'delivered',
        'email.delivery_delayed' => 'delivery_delayed',
        'email.opened' => 'opened',
        'email.clicked' => 'clicked',
        'email.bounced' => 'bounced',
        'email.complained' => 'complained',
        'email.failed' => 'failed',
    ];

    public function __invoke(Request $request): Response
    {
        $secret = (string) config('services.resend.webhook_secret');
        abort_if($secret === '', 404);
        abort_unless($this->verified($request, $secret), 401);

        $type = (string) $request->input('type');

        // An email to the support inbox: fetched and filed by a job, so Resend gets its answer at once.
        if ($type === 'email.received') {
            $id = (string) $request->input('data.email_id');
            if ($id !== '' && app(SettingsService::class)->get('support.receiving')) {
                ReceiveSupportEmail::dispatch($id);
            }

            return response()->noContent();
        }

        $status = self::STATUSES[$type] ?? null;
        $log = $status ? EmailLog::query()->where('provider_id', (string) $request->input('data.email_id'))->first() : null;

        if ($log) {
            $log->recordEvent($status, Carbon::parse($request->input('created_at', 'now')), array_filter([
                'reason' => $this->reason($request),
                'link' => $request->input('data.click.link'),
            ]));

            if (in_array($status, ['bounced', 'complained', 'failed'], true)) {
                StaffAlerts::send('staff_email_failed', ['email' => (string) $log->to, 'email_status' => $status], route('admin.emails.show', $log));
            }
        }

        return response()->noContent();
    }

    private function verified(Request $request, string $secret): bool
    {
        $id = (string) $request->header('svix-id');
        $timestamp = (string) $request->header('svix-timestamp');
        $signatures = (string) $request->header('svix-signature');

        if ($id === '' || ! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }

        $key = base64_decode(str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret, true);
        $expected = base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.".$request->getContent(), (string) $key, true));

        foreach (explode(' ', $signatures) as $signature) {
            [$version, $value] = array_pad(explode(',', $signature, 2), 2, '');

            if ($version === 'v1' && hash_equals($expected, $value)) {
                return true;
            }
        }

        return false;
    }

    private function reason(Request $request): ?string
    {
        $reason = $request->input('data.bounce.message') ?? $request->input('data.failed.reason') ?? $request->input('data.bounce.subType');

        return $reason ? mb_substr((string) $reason, 0, 255) : null;
    }
}
