<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The start journey (the starter's guided onboarding in the member app) is gone: its visit
 * records, its staff alert and the alert's email template.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('analytics_journeys');
        if (Schema::hasTable('staff_alert_settings')) {
            DB::table('staff_alert_settings')->where('type', 'staff_journey_completed')->delete();
        }
        if (Schema::hasTable('email_templates')) {
            DB::table('email_templates')->where('key', 'member.staff_journey_completed')->delete();
        }
    }

    public function down(): void
    {
        // The journey is not coming back; nothing to restore.
    }
};
