<?php

namespace App\Localization;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Collects missing keys during a request and writes them once, at termination,
 * so translation lookups never touch the database.
 */
class MissingTranslationRecorder
{
    public function __construct(private readonly TranslationAliases $aliases) {}

    /** @var array<string, array{locale: string, key: string}> */
    private array $pending = [];

    public function record(string $locale, string $key): void
    {
        $key = $this->aliases->canonical($key);
        if (mb_strlen($key) > 191) {
            return;
        }

        $this->pending[$locale."\0".$key] = ['locale' => $locale, 'key' => $key];
    }

    /**
     * @return list<array{locale: string, key: string}>
     */
    public function pending(): array
    {
        return array_values($this->pending);
    }

    public function flush(): void
    {
        if ($this->pending === []) {
            return;
        }

        $now = now();
        $rows = array_map(fn (array $row) => $row + [
            'occurrences' => 1,
            'first_seen_at' => $now,
            'last_seen_at' => $now,
        ], array_values($this->pending));

        $this->pending = [];

        try {
            DB::table('missing_translations')->upsert(
                $rows,
                ['locale', 'key'],
                ['last_seen_at' => $now, 'occurrences' => DB::raw('occurrences + 1')],
            );
        } catch (Throwable $e) {
            // Reporting gaps must never break the page that revealed them.
            Log::warning('Could not record missing translations.', ['exception' => $e->getMessage()]);
        }
    }
}
