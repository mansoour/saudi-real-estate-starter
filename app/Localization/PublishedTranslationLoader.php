<?php

namespace App\Localization;

use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\Arr;

/**
 * Wraps Laravel's file loader: version-controlled lang/ files first, then the live
 * admin publication for that locale on top. English, the canonical source, is
 * never overridden.
 */
class PublishedTranslationLoader implements Loader
{
    public function __construct(
        private readonly Loader $files,
        private readonly PublishedTranslations $published,
        private readonly string $sourceLocale,
        private readonly TranslationAliases $aliases,
    ) {}

    public function load($locale, $group, $namespace = null)
    {
        $lines = $this->files->load($locale, $group, $namespace);

        if ($group === '*' || ($namespace !== null && $namespace !== '*')) {
            return $lines;
        }

        $publications = $locale === $this->sourceLocale ? [] : $this->published->live($locale)['lines'];
        foreach ($publications[$group] ?? [] as $key => $value) {
            Arr::set($lines, $key, $value);
        }

        $aliases = $this->aliases->all();
        $families = [];
        foreach ($aliases as $alias => $canonical) {
            $families[$canonical][] = $alias;
        }
        $related = array_filter($aliases, fn (string $canonical, string $alias): bool => str_starts_with($alias, $group.'.') || str_starts_with($canonical, $group.'.'), ARRAY_FILTER_USE_BOTH);
        $files = [$group => $this->files->load($locale, $group, $namespace)];
        foreach (array_unique(array_values($related)) as $canonical) {
            [$targetGroup, $targetKey] = explode('.', $canonical, 2);
            $files[$targetGroup] ??= $this->files->load($locale, $targetGroup, $namespace);
            $value = Arr::get($files[$targetGroup], $targetKey);

            if (isset($publications[$targetGroup][$targetKey])) {
                $value = $publications[$targetGroup][$targetKey];
            } else {
                // Old immutable publications can still carry a translation under a legacy key.
                foreach ($families[$canonical] as $alias) {
                    [$aliasGroup, $aliasKey] = explode('.', $alias, 2);
                    if (isset($publications[$aliasGroup][$aliasKey])) {
                        $value = $publications[$aliasGroup][$aliasKey];
                        break;
                    }
                    $files[$aliasGroup] ??= $this->files->load($locale, $aliasGroup, $namespace);
                    $value ??= Arr::get($files[$aliasGroup], $aliasKey);
                }
            }

            if ($targetGroup === $group) {
                Arr::set($lines, $targetKey, $value);
            }
            foreach ($related as $alias => $target) {
                if ($target === $canonical && str_starts_with($alias, $group.'.')) {
                    Arr::set($lines, substr($alias, strlen($group) + 1), $value);
                }
            }
        }

        return $lines;
    }

    public function addNamespace($namespace, $hint)
    {
        $this->files->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path)
    {
        $this->files->addJsonPath($path);
    }

    public function namespaces()
    {
        return $this->files->namespaces();
    }

    /**
     * Anything else (e.g. FileLoader::addPath) goes to the file loader.
     *
     * @param  array<int, mixed>  $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->files->{$method}(...$arguments);
    }
}
