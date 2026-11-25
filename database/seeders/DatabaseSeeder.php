<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * `php artisan migrate --seed`: what every installation needs (ProductionSeeder), plus the
 * labelled demo data everywhere except production. To seed production by hand:
 * `php artisan db:seed --class=ProductionSeeder --force`.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ProductionSeeder::class);

        if (! app()->isProduction() && ! app()->runningUnitTests()) {
            $this->call(DemoSeeder::class);
        }
    }
}
