<?php

namespace App\Console\Commands;

use App\Notifications\StaffAlerts;
use App\Operations\HealthReport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('saas:send-health-alerts')]
#[Description('Tell staff chosen in Admin → Staff alerts which system checks are failing (run daily)')]
class SendHealthAlertsCommand extends Command
{
    public function handle(HealthReport $health): int
    {
        $failing = array_values(array_unique(array_column($health->failing(), 'check')));

        if ($failing !== []) {
            StaffAlerts::send('staff_health_failing', ['count' => count($failing), 'checks' => implode(',', $failing)], route('admin.health.index'));
        }

        $this->info(count($failing).' failing check(s).');

        return self::SUCCESS;
    }
}
