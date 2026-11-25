<?php

namespace App\Console\Commands;

use App\Services\Audit\AuditLogger;
use App\Settings\SecretStore;
use Dotenv\Dotenv;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

#[Signature('secrets:import-env {--path= : The .env file to read, by default the application one}')]
#[Description('Copy integration keys still in .env into the encrypted store (keys already stored are kept); then remove them from .env')]
class ImportEnvSecretsCommand extends Command
{
    public function handle(AuditLogger $audit): int
    {
        $path = (string) ($this->option('path') ?: base_path('.env'));

        if (! is_file($path)) {
            $this->info('No .env file; nothing to import.');

            return self::SUCCESS;
        }

        // Read the file itself: with cached configuration env() no longer sees it.
        $values = Dotenv::parse((string) file_get_contents($path));
        $imported = [];

        foreach (SecretStore::ENV_NAMES as $name => $envName) {
            $value = trim((string) ($values[$envName] ?? ''));

            if ($value === '' || DB::table('integration_secrets')->where('key', $name)->exists()) {
                continue;
            }

            DB::table('integration_secrets')->insert(['key' => $name, 'value' => Crypt::encryptString($value), 'created_at' => now(), 'updated_at' => now()]);
            $imported[] = $name;
            $this->line("Imported {$envName}.");
        }

        if ($imported !== []) {
            Cache::forget(SecretStore::CACHE_KEY);
            $audit->record('integrations.secrets_imported', metadata: ['secrets' => $imported]);
            $this->warn('Now delete these lines from .env: '.implode(', ', array_map(fn ($name) => SecretStore::ENV_NAMES[$name], $imported)).'.');
        }

        $this->info(count($imported).' key(s) imported.');

        return self::SUCCESS;
    }
}
