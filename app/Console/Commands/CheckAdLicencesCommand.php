<?php

namespace App\Console\Commands;

use App\Models\Property;
use App\Notifications\StaffAlerts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Each morning, tells staff about listed properties whose REGA advertising licence has ended or
 * ends soon (config real_estate.ad_license_warning_days). REGA offers no public service to read
 * licences, so the end dates are those staff entered.
 */
#[Signature('properties:check-ad-licences')]
#[Description('Alert staff about listed properties whose advertising licence has ended or ends soon')]
class CheckAdLicencesCommand extends Command
{
    public function handle(): int
    {
        $properties = Property::query()->licenceNeedsAttention()->get(['id', 'ad_license_expires_on']);
        if ($properties->isEmpty()) {
            return self::SUCCESS;
        }
        $today = now(config('saas.business_timezone'))->startOfDay();
        $expired = $properties->filter(fn (Property $property) => $property->ad_license_expires_on->lt($today))->count();

        StaffAlerts::send('staff_ad_licences', ['count' => $properties->count(), 'expired' => $expired], route('admin.properties.index', ['licence' => 'attention']));
        $this->info("{$properties->count()} licences need attention ({$expired} ended).");

        return self::SUCCESS;
    }
}
