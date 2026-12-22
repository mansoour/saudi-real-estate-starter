<?php

use App\Support\RealEstateCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bisha joins the cities, first in their order, with its picture shipped in public/images/cities
 * and its main districts. Staff can rename, reorder or switch them off in Admin, Properties, Cities.
 */
return new class extends Migration
{
    private const DISTRICTS = [
        'al_nakheel' => ['en' => 'Al Nakheel', 'ar' => 'النخيل'],
        'al_khalidiyah' => ['en' => 'Al Khalidiyah', 'ar' => 'الخالدية'],
        'al_rawdah' => ['en' => 'Al Rawdah', 'ar' => 'الروضة'],
        'al_faisaliyah' => ['en' => 'Al Faisaliyah', 'ar' => 'الفيصلية'],
        'al_aziziyah' => ['en' => 'Al Aziziyah', 'ar' => 'العزيزية'],
    ];

    public function up(): void
    {
        if (DB::table('cities')->where('code', 'bisha')->exists()) {
            return;
        }
        $now = now();
        $cityId = DB::table('cities')->insertGetId([
            'code' => 'bisha', 'name' => json_encode(['en' => 'Bisha', 'ar' => 'بيشة'], JSON_UNESCAPED_UNICODE),
            'latitude' => 20.0005, 'longitude' => 42.6052, 'is_active' => true, 'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $order = 0;
        foreach (self::DISTRICTS as $code => $name) {
            DB::table('districts')->insert(['city_id' => $cityId, 'code' => $code, 'name' => json_encode($name, JSON_UNESCAPED_UNICODE), 'is_active' => true, 'sort_order' => ++$order, 'created_at' => $now, 'updated_at' => $now]);
        }
        RealEstateCatalog::forget();
    }

    public function down(): void
    {
        DB::table('cities')->where('code', 'bisha')->delete();
        RealEstateCatalog::forget();
    }
};
