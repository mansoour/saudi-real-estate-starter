<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class AdminNavigationTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    /** Admin pages that are files, redirects or need something set up first. */
    private const SKIP = ['export', 'download', 'staff-alerts/telegram', 'cover-studio', 'backups/', 'translations/'];

    public function test_the_sidebar_groups_pages_by_purpose(): void
    {
        $this->actingAsStaff($this->staff('owner'))->get(route('admin.dashboard'))->assertOk()
            ->assertSeeInOrder([
                __('admin.sections.insights'),
                __('admin.nav.groups.store'), __('admin.sections.orders'), __('admin.sections.catalog'), __('admin.sections.store_setup'),
                __('admin.nav.groups.members'), __('admin.nav.members'), __('admin.sections.billing'),
                __('admin.nav.groups.marketing'), __('admin.sections.marketing'),
                __('admin.nav.groups.website'), __('admin.homepage.title'), __('admin.nav.branding'),
                __('admin.nav.groups.community'),
                __('admin.nav.groups.communication'), __('admin.nav.support'),
                __('admin.nav.groups.system'), __('admin.nav.settings'), __('admin.nav.integrations'),
            ]);
    }

    public function test_every_admin_page_opens_for_the_owner_in_both_languages_with_no_raw_keys(): void
    {
        $owner = $this->staff('owner');
        $pages = collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $route) => in_array('GET', $route->methods(), true) && str_starts_with((string) $route->getName(), 'admin.')
                && ! str_contains($route->uri(), '{') && ! collect(self::SKIP)->contains(fn (string $skip) => str_contains($route->uri(), $skip)))
            ->map(fn (Route $route) => '/'.$route->uri())->values();

        foreach (['en', 'ar'] as $locale) {
            $owner->forceFill(['locale' => $locale])->save();
            foreach ($pages as $page) {
                $response = $this->actingAsStaff($owner)->get($page);
                $this->assertContains($response->getStatusCode(), [200, 301, 302], "{$page} in {$locale}");
                if ($response->getStatusCode() === 200) {
                    $text = strip_tags((string) preg_replace('/<script\b.*?<\/script>|<style\b.*?<\/style>|\s[\w:@.-]+="[^"]*"/s', ' ', $response->getContent()));
                    preg_match_all('/(?<![\w\/.-])(admin|app|public|community|billing|knowledge|chats|telegram|studio|notifications|store)\.[a-z0-9_]+\.[a-z0-9_.]*[a-z0-9_](?![\w\/-])/', $text, $rawKeys);
                    $this->assertSame([], $rawKeys[0], "raw key on {$page} in {$locale}");
                }
            }
        }
    }
}
