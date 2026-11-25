<?php

namespace App\Services\Translations;

use App\Localization\LocaleRegistry;
use App\Localization\LocalizedUrls;
use App\Localization\PublishedTranslations;
use App\Localization\TranslationAliases;
use App\Localization\TranslationInventory;
use App\Localization\TranslationRules;
use App\Models\Locale;
use App\Models\TranslationDraft;
use App\Models\TranslationPublication;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Settings\SettingsService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Draft → validate → publish → (restore) for admin-managed translations.
 */
class TranslationWorkflowService
{
    public function __construct(
        private readonly TranslationInventory $inventory,
        private readonly TranslationRules $rules,
        private readonly LocaleRegistry $locales,
        private readonly PublishedTranslations $published,
        private readonly AuditLogger $audit,
        private readonly TranslationAliases $aliases,
    ) {}

    /**
     * Validates one proposed value. Returns problem codes (empty when acceptable).
     *
     * @return list<string>
     */
    public function problems(string $locale, string $group, string $key, string $value): array
    {
        [$group, $key] = explode('.', $this->aliases->canonical($group.'.'.$key), 2);
        $english = $this->inventory->source($group)[$key] ?? null;

        if ($english === null) {
            return ['unknown_key'];
        }

        return $this->rules->problems($english, $value, $this->locales->pluralForms($locale), $this->aliases->isClientKey($group.'.'.$key));
    }

    /**
     * Saves drafts ({group: {key: value}}). An empty value, or one equal to what is
     * already live, removes the draft. Returns [saved count, problems by "group.key"].
     *
     * @param  array<string, array<string, string|null>>  $entries
     * @return array{saved: int, removed: int, problems: array<string, list<string>>}
     */
    public function saveDrafts(string $locale, array $entries, User $editor, string $via = 'editor'): array
    {
        $this->assertEditable($locale);

        $saved = 0;
        $removed = 0;
        $problems = [];

        $normalized = [];
        foreach ($entries as $group => $lines) {
            foreach ($lines as $key => $value) {
                $canonical = $this->aliases->canonical($group.'.'.$key);
                [$targetGroup, $targetKey] = explode('.', $canonical, 2);
                if (array_key_exists($targetKey, $normalized[$targetGroup] ?? []) && $normalized[$targetGroup][$targetKey] !== $value) {
                    $problems[$canonical] = ['alias_conflict'];
                }
                $normalized[$targetGroup][$targetKey] = $value;
            }
        }
        $entries = $normalized;

        DB::transaction(function () use ($locale, $entries, $editor, &$saved, &$removed, &$problems) {
            foreach ($entries as $group => $lines) {
                $live = $this->inventory->effective($locale, $group);

                foreach ($lines as $key => $value) {
                    if (isset($problems[$group.'.'.$key])) {
                        continue;
                    }
                    $value = is_string($value) ? str_replace("\r\n", "\n", $value) : '';
                    $query = TranslationDraft::query()->where(['locale' => $locale, 'group' => $group, 'key' => $key]);

                    if (trim($value) === '' || ($live[$key] ?? null) === $value) {
                        $removed += $query->delete();

                        continue;
                    }

                    if ($found = $this->problems($locale, $group, $key, $value)) {
                        $problems["{$group}.{$key}"] = $found;

                        continue;
                    }

                    TranslationDraft::query()->updateOrCreate(
                        ['locale' => $locale, 'group' => $group, 'key' => $key],
                        ['value' => $value, 'updated_by' => $editor->getKey()],
                    );
                    $saved++;
                }
            }
        });

        if ($saved > 0 || $removed > 0) {
            $this->audit->record('translations.drafts_saved', Locale::find($locale), ['saved' => $saved, 'removed' => $removed, 'via' => $via], actor: $editor);
        }

        return ['saved' => $saved, 'removed' => $removed, 'problems' => $problems];
    }

    /**
     * Publishes every draft for the locale as a new version.
     */
    public function publish(string $locale, User $publisher): TranslationPublication
    {
        $this->assertEditable($locale);

        $publication = DB::transaction(function () use ($locale, $publisher) {
            Locale::query()->lockForUpdate()->findOrFail($locale);

            $drafts = TranslationDraft::query()->where('locale', $locale)->get();

            if ($drafts->isEmpty()) {
                throw new InvalidArgumentException('Nothing to publish.');
            }

            // Re-validate: English source text may have changed since the drafts were saved.
            foreach ($drafts as $draft) {
                if ($this->problems($locale, $draft->group, $draft->key, $draft->value) !== []) {
                    throw new InvalidDraftsException($locale, "{$draft->group}.{$draft->key}");
                }
            }

            $lines = $this->liveLines($locale);

            foreach ($drafts as $draft) {
                $lines[$draft->group][$draft->key] = $draft->value;
            }

            $publication = $this->createVersion($locale, $lines, $drafts->count(), $publisher);
            TranslationDraft::query()->where('locale', $locale)->delete();

            return $publication;
        });

        $this->published->flush($locale);
        $this->audit->record('translations.published', Locale::find($locale), ['version' => $publication->version, 'changes' => $publication->change_count], actor: $publisher);

        return $publication;
    }

    /**
     * Makes an earlier version live again by publishing its snapshot as a new version.
     */
    public function restore(string $locale, int $version, User $publisher): TranslationPublication
    {
        $this->assertEditable($locale);

        $publication = DB::transaction(function () use ($locale, $version, $publisher) {
            Locale::query()->lockForUpdate()->findOrFail($locale);

            $source = TranslationPublication::query()->where(['locale' => $locale, 'version' => $version])->firstOrFail();

            return $this->createVersion($locale, $source->lines, 0, $publisher, restoredFrom: $version);
        });

        $this->published->flush($locale);
        $this->audit->record('translations.restored', Locale::find($locale), ['version' => $publication->version, 'restored_from' => $version], actor: $publisher);

        return $publication;
    }

    /**
     * Effective strings for export: {group: {dotted.key: value}} for every translated source key.
     *
     * @return array<string, array<string, string>>
     */
    public function export(string $locale): array
    {
        $export = [];

        foreach ($this->inventory->groups() as $group) {
            $effective = $this->inventory->effective($locale, $group);
            $lines = array_intersect_key($effective, $this->inventory->source($group));

            if ($lines !== []) {
                ksort($lines);
                $export[$group] = $lines;
            }
        }

        return $export;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createLocale(array $attributes, User $actor): Locale
    {
        $locale = Locale::create([
            ...$attributes,
            'is_active' => false,
            'sort_order' => (int) Locale::query()->max('sort_order') + 1,
        ]);

        $this->audit->record('locales.created', $locale, ['code' => $locale->code, 'direction' => $locale->direction], actor: $actor);

        return $locale;
    }

    /**
     * Shows or hides a language for visitors. Any language may be hidden, English included, as
     * long as one stays on. Hiding the site's main language makes the first one still on the
     * main language; its code is returned then.
     */
    public function setActive(Locale $locale, bool $active, User $actor): ?string
    {
        if (! $active && Locale::query()->where('is_active', true)->whereKeyNot($locale->getKey())->doesntExist()) {
            throw new InvalidArgumentException('At least one language stays active.');
        }

        $wasMain = ! $active && app(LocalizedUrls::class)->defaultLocale() === $locale->code;
        $locale->forceFill(['is_active' => $active])->save();

        $this->audit->record($active ? 'locales.activated' : 'locales.deactivated', $locale, ['code' => $locale->code], actor: $actor);

        if (! $wasMain) {
            return null;
        }

        $main = app(LocalizedUrls::class)->defaultLocale();
        app(SettingsService::class)->update(['appearance.default_locale' => $main], $actor);

        return $main;
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function liveLines(string $locale): array
    {
        $latest = TranslationPublication::query()->where('locale', $locale)->orderByDesc('version')->first();

        return $latest?->lines ?? [];
    }

    /**
     * @param  array<string, array<string, string>>  $lines
     */
    private function createVersion(string $locale, array $lines, int $changes, User $publisher, ?int $restoredFrom = null): TranslationPublication
    {
        $next = (int) TranslationPublication::query()->where('locale', $locale)->max('version') + 1;

        return TranslationPublication::create([
            'locale' => $locale,
            'version' => $next,
            'lines' => $lines,
            'change_count' => $changes,
            'restored_from_version' => $restoredFrom,
            'published_by' => $publisher->getKey(),
        ]);
    }

    private function assertEditable(string $locale): void
    {
        if ($locale === config('app.fallback_locale')) {
            throw new InvalidArgumentException('English is the canonical source and is edited in the language files, not here.');
        }

        if ($this->locales->find($locale) === null) {
            throw new InvalidArgumentException("Unknown locale [{$locale}].");
        }
    }
}
