<?php

namespace App\Console\Commands;

use Database\Seeders\DemoSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Removes the labelled demo data that DemoSeeder added: it records every row it creates
 * (by model and id) under the `demo_data` setting, and this deletes exactly those rows,
 * newest kind first, so nothing staff or members created is touched.
 */
#[Signature('saas:remove-sample-data {--force : Do not ask for confirmation}')]
#[Description('Remove the labelled demo data added by the demo seeder (demo members, posts, threads, tasks, payments)')]
class RemoveSampleDataCommand extends Command
{
    public function handle(): int
    {
        $recorded = json_decode((string) DB::table('settings')->where('key', DemoSeeder::SETTING)->value('value'), true);
        if (! is_array($recorded) || $recorded === []) {
            $this->info('No demo data to remove.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Remove the demo data ('.array_sum(array_map('count', $recorded)).' records)?')) {
            return self::FAILURE;
        }

        $removed = 0;
        DB::transaction(function () use ($recorded, &$removed) {
            // Created last, removed first: children before the rows they belong to.
            foreach (array_reverse($recorded, true) as $class => $ids) {
                if (! is_subclass_of($class, Model::class)) {
                    continue;
                }
                $query = method_exists($class, 'bootSoftDeletes') ? $class::query()->withTrashed() : $class::query();
                $removed += $query->whereKey($ids)->get()
                    ->each(fn (Model $record) => method_exists($record, 'forceDelete') ? $record->forceDelete() : $record->delete())->count();
            }
            DB::table('settings')->where('key', DemoSeeder::SETTING)->delete();
        });

        $this->info("Removed {$removed} demo records.");

        return self::SUCCESS;
    }
}
