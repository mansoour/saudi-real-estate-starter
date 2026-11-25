<?php

namespace Tests\Feature\Admin;

use App\Models\Page;
use App\Services\Blog\ArticleIdeas;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class SitePagesAndMenuTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_a_hidden_page_is_gone_for_visitors_and_from_the_menu_footer_and_sitemap_but_staff_still_see_it(): void
    {
        $owner = $this->staff('owner');
        $this->get('/')->assertSee(route('help'), false);

        $this->actingAsStaff($owner)->patch(route('admin.pages.visibility', 'help'))->assertSessionHas('status', 'page-hidden');
        auth()->logout();

        $this->get('/help')->assertNotFound();
        $home = $this->get('/')->assertOk();
        $this->assertStringNotContainsString('href="'.route('help').'"', $home->getContent());
        $this->assertStringNotContainsString('<loc>'.route('help').'</loc>', $this->get(route('sitemap'))->getContent());
        $this->assertNull($this->appBootstrap()['urls']['help']);

        // Staff who manage pages still open it; showing it brings it back for everyone.
        $this->actingAsStaff($owner)->get('/help')->assertOk();
        $this->actingAsStaff($owner)->patch(route('admin.pages.visibility', 'help'))->assertSessionHas('status', 'page-shown');
        auth()->logout();
        $this->get('/help')->assertOk();
    }

    public function test_pages_that_payments_sign_in_or_the_law_need_cannot_be_hidden(): void
    {
        $staff = $this->actingAsStaff($this->staff('owner'));

        foreach (['pricing', 'privacy', 'checkout', 'home', 'contact'] as $key) {
            $staff->patch(route('admin.pages.visibility', $key))->assertNotFound();
        }
        $this->get('/pricing')->assertOk();
    }

    public function test_a_custom_version_replaces_a_pages_text_and_keeps_its_plans(): void
    {
        $staff = $this->actingAsStaff($this->staff('owner'));
        $staff->get(route('admin.pages.create', ['slug' => 'pricing']))->assertOk()->assertSee('data-test="custom-version-note"', false);

        // Only the title is needed: the page's own text is optional here.
        $staff->post(route('admin.pages.store'), ['slug' => 'pricing', 'title' => ['en' => 'Fixture plans'], 'summary' => ['en' => 'Fixture intro.'], 'body' => ['en' => ''], 'is_published' => '0'])
            ->assertSessionHasNoErrors();
        $this->get('/pricing')->assertSee(__('public.pricing.subscriptions.title')); // a draft changes nothing

        Page::query()->where('slug', 'pricing')->update(['is_published' => true, 'body' => json_encode(['en' => '## Fixture terms'])]);
        $this->get('/pricing')->assertOk()
            ->assertSee('Fixture plans')->assertSee('Fixture intro.')->assertSee('<h2>Fixture terms</h2>', false)
            ->assertDontSee(__('public.pricing.intro'))->assertDontSee(__('public.pricing.subscriptions.title'))
            ->assertSee('data-test="plan-cards"', false);
        // It shows on the pricing page only.
        $this->get('/pages/pricing')->assertNotFound();
    }

    public function test_pages_that_work_as_they_are_have_no_custom_version(): void
    {
        $this->actingAsStaff($this->staff('owner'))
            ->post(route('admin.pages.store'), ['slug' => 'checkout', 'title' => ['en' => 'Fixture'], 'body' => ['en' => 'Fixture'], 'is_published' => '1'])
            ->assertSessionHasErrors('slug');
    }

    public function test_staff_rename_reorder_and_add_menu_items_in_each_language(): void
    {
        $owner = $this->staff('owner');
        $this->get('/')->assertSee(__('ui.nav.pricing'));

        $this->actingAsStaff($owner)->get(route('admin.pages.menu'))->assertOk()->assertSee('data-test="site-menu-form"', false);
        $this->actingAsStaff($owner)->put(route('admin.pages.menu.update'), ['items' => [
            ['target' => 'page:about', 'label' => ['en' => 'Our story', 'ar' => 'قصتنا'], 'enabled' => '1'],
            ['target' => 'page:pricing', 'label' => ['en' => 'Pricing', 'ar' => ''], 'enabled' => '1'],
            ['target' => 'page:blog', 'label' => ['en' => '', 'ar' => ''], 'enabled' => '0'],
            ['target' => 'link', 'url' => 'https://example.test/guide', 'label' => ['en' => 'Fixture guide', 'ar' => 'دليل تجريبي'], 'enabled' => '1'],
        ]])->assertRedirect(route('admin.pages.menu'))->assertSessionHas('status', 'menu-saved');
        auth()->logout();

        $menu = $this->get('/')->assertOk()->getContent();
        $start = strpos($menu, 'data-test="site-menu"');
        $menu = substr($menu, $start, strpos($menu, 'data-test="mobile-menu"') - $start);
        $this->assertLessThan(strpos($menu, 'Pricing'), strpos($menu, 'Our story'));
        $this->assertMatchesRegularExpression('#href="https://example.test/guide"\s+target="_blank"#', $menu);
        $this->assertStringNotContainsString(__('ui.nav.blog'), $menu); // switched off
        $this->assertStringNotContainsString(__('ui.nav.pricing'), $menu); // renamed
        // Arabic: its own name, or the built-in one when left empty.
        $this->withSession(['locale' => 'ar'])->get('/')->assertSee('قصتنا')->assertSee(__('ui.nav.pricing', [], 'ar'))->assertSee('دليل تجريبي');

        // The app's header gets the same menu, with every language's name.
        $items = $this->appBootstrap()['siteMenu'];
        $this->assertSame(['about', 'pricing'], array_column(array_slice($items, 0, 2), 'key'));
        $this->assertEquals(['ar' => 'قصتنا', 'en' => 'Our story'], $items[0]['labels']);

        // A hidden page's item is left out; the built-in menu can be brought back.
        $this->actingAsStaff($owner)->patch(route('admin.pages.visibility', 'about'));
        $this->assertNotContains('about', array_column($this->appBootstrap()['siteMenu'], 'key'));
        $this->actingAsStaff($owner)->delete(route('admin.pages.menu.reset'))->assertSessionHas('status', 'menu-reset');
        $this->assertContains('help', array_column($this->appBootstrap()['siteMenu'], 'key'));
    }

    public function test_menu_links_must_be_this_sites_pages_or_https(): void
    {
        $this->actingAsStaff($this->staff('owner'))->put(route('admin.pages.menu.update'), ['items' => [
            ['target' => 'link', 'url' => 'javascript:alert(1)', 'label' => ['en' => 'Bad'], 'enabled' => '1'],
            ['target' => 'page:nowhere', 'enabled' => '1'],
            ['target' => 'link', 'url' => '', 'enabled' => '1'],
        ]])->assertSessionHasErrors(['items.0.url', 'items.1.target', 'items.2.url']);
    }

    public function test_switching_the_blog_off_hides_it_everywhere_and_greys_it_out_in_the_menu_editor(): void
    {
        $owner = $this->staff('owner');
        $this->get('/')->assertSee('href="'.route('blog.index').'"', false);

        app(SettingsService::class)->update(['blog.enabled' => false], $owner);

        $this->get(route('blog.index'))->assertNotFound();
        $this->assertStringNotContainsString('href="'.route('blog.index').'"', $this->get('/')->getContent());
        $this->assertStringNotContainsString('<loc>'.route('blog.index').'</loc>', $this->get(route('sitemap'))->getContent());
        $this->assertNull($this->appBootstrap()['urls']['blog']);
        $this->assertSame(0, app(ArticleIdeas::class)->find(), 'no AI article ideas while it is off');

        // Staff who manage pages still open it, and the menu editor shows it greyed out with why.
        $this->actingAsStaff($owner)->get(route('blog.index'))->assertOk();
        $this->actingAsStaff($owner)->get(route('admin.pages.menu'))->assertOk()->assertSee('"page:blog"', false)->assertSee('data-test="menu-item-off"', false);
    }

    /** @return array<string, mixed> */
    private function appBootstrap(): array
    {
        preg_match('/data-bootstrap="([^"]+)"/', $this->get('/app')->getContent(), $match);

        return json_decode(html_entity_decode($match[1]), true);
    }
}
