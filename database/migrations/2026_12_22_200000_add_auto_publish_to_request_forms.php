<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * An owner's listing (the "list your property" form) either waits for staff to approve it, or is
 * listed straight away once it is sent (and paid, when it costs something). Off: staff approve.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('request_forms', function (Blueprint $table) {
            $table->boolean('auto_publish')->default(false)->after('requires_login');
        });
        Cache::forget('request_forms.v2');
        Cache::forget('request_forms.v3');
    }

    public function down(): void
    {
        Schema::table('request_forms', function (Blueprint $table) {
            $table->dropColumn('auto_publish');
        });
    }
};
