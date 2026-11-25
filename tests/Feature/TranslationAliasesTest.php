<?php

namespace Tests\Feature;

use App\Localization\TranslationAliases;
use Tests\TestCase;

class TranslationAliasesTest extends TestCase
{
    public function test_the_starter_ships_without_aliases(): void
    {
        $this->assertSame([], app(TranslationAliases::class)->all());
    }

    public function test_an_alias_reads_its_shared_message_in_every_language(): void
    {
        config(['translation_aliases' => ['ui.fixture_alias' => 'ui.actions.cancel']]);
        app('translator')->setLoaded([]);
        $aliases = app(TranslationAliases::class);

        $this->assertTrue($aliases->isAlias('ui.fixture_alias'));
        $this->assertSame('ui.actions.cancel', $aliases->canonical('ui.fixture_alias'));
        foreach (['en', 'ar'] as $locale) {
            $this->assertSame(__('ui.actions.cancel', [], $locale), __('ui.fixture_alias', [], $locale));
        }
    }
}
