<?php

namespace App\Console\Commands;

use App\Notifications\OperationsAlert;
use App\Operations\HealthReport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

#[Signature('saas:ops-check')]
#[Description('Run the operations health checks and email OPS_ALERT_EMAIL about new failures')]
class OpsCheckCommand extends Command
{
    public function handle(HealthReport $report): int
    {
        $failures = $report->failing();

        foreach ($failures as $failure) {
            $this->line("FAILED {$failure['check']}: {$failure['message']}");
        }

        // Each problem is emailed once per alert_repeat_hours, not on every run. It is
        // marked as alerted only after the email went out, so a mail failure retries.
        $key = fn (array $failure) => 'ops.alerted.'.$failure['check'].'.'.$failure['message'];
        $new = array_values(array_filter($failures, fn (array $failure) => ! Cache::has($key($failure))));

        $recipient = config('saas.operations.alert_email');

        if ($new !== [] && filled($recipient)) {
            Notification::route('mail', $recipient)->notifyNow(new OperationsAlert($new));

            foreach ($new as $failure) {
                Cache::put($key($failure), true, now()->addHours(config('saas.operations.alert_repeat_hours')));
            }

            $this->warn(count($new).' new problem(s) emailed to '.$recipient.'.');
        } elseif ($new !== []) {
            $this->warn('OPS_ALERT_EMAIL is not set; nobody was alerted.');
        }

        if ($failures === []) {
            $this->info('All operations checks pass.');
        }

        return $failures === [] ? self::SUCCESS : self::FAILURE;
    }
}
