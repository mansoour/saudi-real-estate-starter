<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The cookie-style welcome card is gone: a new visitor now gets their first live card instead
 * (engagement.first_card). Its saved settings go with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->whereIn('key', [
            'engagement.welcome_card', 'engagement.welcome_card_minutes', 'engagement.welcome_card_title', 'engagement.welcome_card_body',
        ])->delete();
    }

    public function down(): void
    {
        // Nothing to bring back.
    }
};
