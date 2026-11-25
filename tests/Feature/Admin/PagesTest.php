<?php

namespace Tests\Feature\Admin;

use App\Models\Page;
use App\Support\SitePages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_staff_publish_a_new_page_in_each_language_listed_in_the_footer(): void
    {
        $this->actingAsStaff($this->staff('owner'))->post(route('admin.pages.store'), [
            'slug' => 'fixture-productivity-tips',
            'title' => ['en' => 'Fixture Tips', 'ar' => 'نصائح تجريبية'],
            'body' => ['en' => "## Start early\n\n- Gather documents", 'ar' => '## ابدأ مبكرًا'],
            'is_published' => '1',
            'footer_group' => 'support',
        ])->assertRedirect(route('admin.pages.index'));

        $this->get('/pages/fixture-productivity-tips')->assertOk()->assertSee('Fixture Tips')->assertSee('<h2>Start early</h2>', false)->assertSee('<li>Gather documents</li>', false);
        $this->get('/pricing')->assertSee('Fixture Tips'); // in the footer
        $this->withSession(['locale' => 'ar'])->get('/pages/fixture-productivity-tips')->assertSee('نصائح تجريبية');
    }

    public function test_a_draft_is_published_from_the_list_and_every_site_page_links_to_its_text(): void
    {
        $owner = $this->staff('owner');
        $page = Page::query()->create(['slug' => 'fixture-draft', 'title' => ['en' => 'Fixture Draft'], 'body' => ['en' => 'Fixture body.'], 'is_published' => false]);
        $this->get('/pages/fixture-draft')->assertNotFound();

        $html = $this->actingAsStaff($owner)->get(route('admin.pages.index'))->assertOk()
            ->assertSee('data-test="page-publish"', false)->assertSee('data-test="site-pages"', false)->getContent();
        $this->assertSame(count(SitePages::PAGES), preg_match_all('/data-test="site-page-[a-z-]+"/', $html));
        // Every page has a name, never a raw translation key.
        $this->assertStringNotContainsString('admin.pages.', $html);
        $this->assertStringContainsString(e(route('admin.translations.edit', ['locale' => 'ar', 'search' => 'public.pricing.'])), $html);

        $this->actingAsStaff($owner)->patch(route('admin.pages.publish', $page))->assertRedirect(route('admin.pages.index'));
        $this->assertTrue($page->fresh()->is_published);
        $this->get('/pages/fixture-draft')->assertOk()->assertSee('Fixture Draft');
    }

    public function test_a_published_page_replaces_a_built_in_page_and_deleting_it_brings_the_built_in_back(): void
    {
        $this->get('/privacy')->assertOk()->assertSee(__('legal.privacy.title'));
        $page = Page::query()->create(['slug' => 'privacy', 'title' => ['en' => 'Fixture Privacy'], 'body' => ['en' => 'Fixture privacy text.'], 'is_published' => false]);

        $this->get('/privacy')->assertDontSee('Fixture privacy text.'); // a draft changes nothing

        $page->update(['is_published' => true]);
        $this->get('/privacy')->assertSee('Fixture privacy text.');

        $this->actingAsStaff($this->staff('owner'))->delete(route('admin.pages.destroy', $page));
        $this->get('/privacy')->assertDontSee('Fixture privacy text.')->assertSee(__('legal.privacy.title'));
    }

    public function test_page_content_cannot_run_scripts(): void
    {
        Page::query()->create(['slug' => 'fixture-unsafe', 'title' => ['en' => 'Fixture'], 'body' => ['en' => "<script>alert(1)</script>\n\n[click](javascript:alert(1))"], 'is_published' => true]);

        $this->get('/pages/fixture-unsafe')->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('href="javascript:', false);
    }

    public function test_the_cookie_policy_is_a_page_and_unknown_pages_are_not_found(): void
    {
        $this->get('/cookies')->assertOk()->assertSee(__('legal.cookies.sections.necessary.title'))->assertSee(__('legal.cookies.sections.necessary.body'));
        $this->get('/pages/fixture-missing')->assertNotFound();
    }

    public function test_refund_policy_has_a_public_address_and_admin_can_replace_the_draft(): void
    {
        // The placeholder policy says it is a draft; a page staff publish replaces it.
        $this->get(route('refunds'))->assertOk()->assertSee(__('legal.refunds.title'))->assertSee('data-test="draft-notice"', false)->assertSee(route('contact'), false);
        $this->actingAsStaff($this->staff('owner'))->post(route('admin.pages.store'), [
            'slug' => 'refunds', 'title' => ['en' => 'Fixture refund policy', 'ar' => 'Fixture Arabic refund policy'],
            'body' => ['en' => 'Fixture finalized policy content.', 'ar' => 'Fixture Arabic policy content.'],
            'is_published' => 1, 'footer_group' => 'legal',
        ])->assertRedirect(route('admin.pages.index'));

        $page = Page::query()->where('slug', 'refunds')->sole();
        $this->assertSame(route('refunds'), $page->url());
        $this->get(route('refunds'))->assertSee('Fixture finalized policy content.')->assertDontSee('data-test="draft-notice"', false);
        $this->withSession(['locale' => 'ar'])->get(route('refunds'))->assertSee('Fixture Arabic policy content.');
        $this->get(route('admin.pages.index'))->assertSee('refunds');
        $this->delete(route('admin.pages.destroy', $page))->assertRedirect();
        $this->get(route('refunds'))->assertSee(__('legal.refunds.title'));
    }

    public function test_only_page_managers_edit_pages(): void
    {
        $this->actingAsStaff($this->staff('translator'))->get(route('admin.pages.index'))->assertForbidden();
    }
}
