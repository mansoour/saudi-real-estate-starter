<?php

namespace Tests\Unit;

use App\Localization\CatalogConverter;
use PHPUnit\Framework\TestCase;

class CatalogConverterTest extends TestCase
{
    public function test_placeholders_become_vue_i18n_named_arguments(): void
    {
        $converter = new CatalogConverter;

        $this->assertSame('Signed in as {name}', $converter->convertString('Signed in as :name'));
        $this->assertSame('Try again in {seconds} seconds at 10:30.', $converter->convertString('Try again in :seconds seconds at 10:30.'));
        $this->assertSame([], $converter->problems());
    }

    public function test_vue_i18n_syntax_characters_are_escaped_as_literals(): void
    {
        $converter = new CatalogConverter;

        $this->assertSame("Email {'@'} {name} {'{'}x{'}'} costs {'$'}5", $converter->convertString('Email @ :name {x} costs $5'));
    }

    public function test_plural_forms_are_kept_in_order(): void
    {
        $converter = new CatalogConverter;

        $this->assertSame('{count} saved item | {count} saved items', $converter->convertString(':count saved item|:count saved items'));
        $this->assertSame([], $converter->problems());
    }

    public function test_constructs_vue_i18n_cannot_express_are_reported(): void
    {
        $converter = new CatalogConverter;

        $converter->convertString('{0} None|[1,*] Some', 'app.items');
        $converter->convertString(':Attribute is required', 'app.field');

        $this->assertSame([
            'app.items: interval plural syntax is not supported in client catalogs',
            'app.items: interval plural syntax is not supported in client catalogs',
            'app.field: case-transforming placeholder :Attribute is not supported in client catalogs',
        ], $converter->problems());
    }

    public function test_nested_groups_convert_and_empty_groups_are_dropped(): void
    {
        $converter = new CatalogConverter;

        $this->assertSame(
            ['home' => ['title' => 'Hi {name}']],
            $converter->convert(['home' => ['title' => 'Hi :name'], 'attributes' => [], 'custom' => ['x' => []]]),
        );
    }

    public function test_placeholder_names_are_compared_case_insensitively(): void
    {
        $this->assertSame(['attribute', 'max'], CatalogConverter::placeholders('The :attribute may not exceed :max (:Attribute).'));
    }
}
