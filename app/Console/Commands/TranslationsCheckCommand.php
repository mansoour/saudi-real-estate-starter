<?php

namespace App\Console\Commands;

use App\Localization\TranslationChecker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('translations:check')]
#[Description('Fail when an active locale is missing keys, or has placeholder/plural mismatches against English')]
class TranslationsCheckCommand extends Command
{
    public function handle(TranslationChecker $checker): int
    {
        $problems = $checker->problems();

        foreach ($problems as $problem) {
            $this->line($problem);
        }

        if ($problems !== []) {
            $this->error(count($problems).' translation problem(s) found.');

            return self::FAILURE;
        }

        $this->info('Translations are complete and consistent.');

        return self::SUCCESS;
    }
}
