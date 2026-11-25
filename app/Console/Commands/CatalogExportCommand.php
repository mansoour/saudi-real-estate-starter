<?php

namespace App\Console\Commands;

use App\Localization\CatalogService;
use App\Localization\PublishedTranslations;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

#[Signature('catalog:export {--check : Fail instead of writing when the bundled catalogs are out of date}')]
#[Description('Write the bundled vue-i18n fallback catalogs for the Vue member app and the Chrome extension')]
class CatalogExportCommand extends Command
{
    public function handle(PublishedTranslations $published): int
    {
        // The bundled catalogs come from the language files only: edits published in
        // administration reach the apps at runtime, and differ between installations.
        $published->ignore();
        $catalogs = app(CatalogService::class);
        $stale = [];

        foreach (config('saas.localization.bundled_catalogs') as $directory => $groups) {
            foreach (config('saas.localization.bundled_locales') as $locale) {
                $catalog = $catalogs->catalog($locale);
                $json = json_encode(
                    ['version' => $catalog['version'], 'messages' => array_intersect_key($catalog['messages'], array_flip($groups))],
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                )."\n";
                $path = "{$directory}/{$locale}.json";

                if ($this->option('check')) {
                    if (! File::exists($path) || str_replace("\r\n", "\n", File::get($path)) !== $json) {
                        $stale[] = $path;
                    }

                    continue;
                }

                File::ensureDirectoryExists($directory);
                File::put($path, $json);
                $this->info("Wrote {$path}");
            }
        }

        if ($stale !== []) {
            $this->error('Bundled catalogs are out of date: '.implode(', ', $stale).'. Run `php artisan catalog:export`.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
