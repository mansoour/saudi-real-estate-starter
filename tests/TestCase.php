<?php

namespace Tests;

use App\Support\PublicUrl;
use Database\Seeders\ProductionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Tests that refresh the database start from what a new installation has: roles, plans, settings. */
    protected bool $seed = true;

    /** @var class-string */
    protected string $seeder = ProductionSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        // The extension sends its version with every request (a minimum version is set by default).
        $this->withHeader('X-Extension-Version', '9.9.9');
        // Fetched addresses are checked to be public; test hosts (example.test…) resolve to a public address.
        PublicUrl::resolveUsing(fn (string $host) => ['93.184.216.34']);
    }

    protected function tearDown(): void
    {
        PublicUrl::resolveUsing(null);
        parent::tearDown();
    }
}
