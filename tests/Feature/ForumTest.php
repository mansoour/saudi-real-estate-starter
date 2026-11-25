<?php

namespace Tests\Feature;

use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumReport;
use App\Models\ForumThread;
use App\Models\MemberProfile;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class ForumTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    /**
     * A main category grouping two sections (fixture data), beside the flat categories a new
     * installation has. The first section offers two labels as thread prefixes.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $main = ForumCategory::query()->create(['slug' => 'fixture-main', 'title' => ['en' => 'Fixture main', 'ar' => 'قسم اختبار'], 'sort_order' => 10, 'view_access' => 'public', 'post_access' => 'members']);
        ForumCategory::query()->create(['parent_id' => $main->id, 'slug' => 'fixture-section', 'title' => ['en' => 'Fixture section', 'ar' => 'فرع اختبار'], 'sort_order' => 1, 'view_access' => 'public', 'post_access' => 'members',
            'prefix_type' => 'list', 'prefixes' => [['key' => 'tracks', 'en' => 'Tracks', 'ar' => 'المسارات'], ['key' => 'applying', 'en' => 'Applying', 'ar' => 'التقديم']]]);
        ForumCategory::query()->create(['parent_id' => $main->id, 'slug' => 'fixture-other', 'title' => ['en' => 'Fixture other section', 'ar' => 'فرع آخر'], 'sort_order' => 2, 'view_access' => 'public', 'post_access' => 'members']);
    }

    private function member(string $username): User
    {
        return MemberProfile::factory()->create(['username' => $username])->user;
    }

    private function section(string $slug = 'fixture-section'): ForumCategory
    {
        return ForumCategory::query()->where('slug', $slug)->firstOrFail();
    }

    private function startThread(User $author, string $title = 'Fixture question about the product', string $body = 'Fixture body for the question.', string $slug = 'fixture-section'): ForumThread
    {
        $this->actingAs($author)->post(route('community.threads.store'), ['category' => $slug, 'title' => $title, 'body' => $body])->assertRedirect();

        return ForumThread::query()->latest('id')->firstOrFail();
    }

    public function test_the_categories_and_their_sections_are_listed(): void
    {
        $this->get(route('community.index'))->assertOk()
            ->assertSee('data-test="category-fixture-main"', false)
            ->assertSee('data-test="category-general"', false)
            ->assertSee('Fixture section');
        $this->withSession(['locale' => 'ar'])->get(route('community.index'))->assertSee('فرع اختبار');
    }

    public function test_a_category_shows_only_the_threads_of_the_chosen_label(): void
    {
        $author = $this->member('fixture_author');
        foreach (['tracks' => 'Fixture thread about tracks', 'applying' => 'Fixture thread about applying'] as $label => $title) {
            $this->actingAs($author)->post(route('community.threads.store'), ['category' => 'fixture-section', 'prefix' => $label, 'title' => $title, 'body' => 'Fixture body for the question.'])->assertRedirect();
        }

        [$tracks, $applying] = [ForumThread::query()->where('prefix', 'tracks')->sole()->title, ForumThread::query()->where('prefix', 'applying')->sole()->title];

        $this->get(route('community.categories.show', ['fixture-section', 'label' => 'applying']))->assertOk()
            ->assertSee('data-test="label-filter"', false)->assertSee($applying)->assertDontSee($tracks);
        // An unknown label shows every thread.
        $this->get(route('community.categories.show', ['fixture-section', 'label' => 'nope']))->assertSee($tracks)->assertSee($applying);
    }

    public function test_a_member_starts_a_thread_others_reply_and_the_author_is_notified(): void
    {
        Notification::fake();
        $author = $this->member('fixture_author');
        $replier = $this->member('fixture_replier');
        $thread = $this->startThread($author);

        $this->actingAs($replier)->post(route('community.posts.store', $thread), ['body' => 'Fixture reply **bold**.'])->assertRedirect();

        $thread->refresh();
        $this->assertSame(1, $thread->replies_count);
        $this->assertSame($replier->id, $thread->last_post_user_id);
        $this->assertSame(1, $this->section()->threads_count);
        $this->assertSame(2, $this->section()->posts_count);
        Notification::assertSentTo($author, MemberNotification::class, fn ($n) => $n->type === 'forum_reply' && $n->params['thread'] === 'Fixture Question About the Product');
        Notification::assertNotSentTo($replier, MemberNotification::class);

        $this->get($thread->url())->assertOk()->assertSee('<strong>bold</strong>', false)->assertSee('Fixture body for the question.');
    }

    public function test_english_thread_titles_are_saved_in_title_case_and_arabic_titles_as_written(): void
    {
        $author = $this->member('fixture_author');

        $this->assertSame('How to Apply for the MBA with an IELTS Score', $this->startThread($author, 'how to apply for the MBA with an ielts score')->title);
        $this->assertSame('سؤال عن القبول في جامعة ليدز', $this->startThread($author, 'سؤال عن القبول في جامعة ليدز')->title);
    }

    public function test_views_are_counted_once_per_visitor_session(): void
    {
        $thread = $this->startThread($this->member('fixture_author'));

        $this->get($thread->url());
        $this->get($thread->url());
        $this->assertSame(1, $thread->fresh()->views_count);

        $this->flushSession();
        $this->get($thread->url());
        $this->assertSame(2, $thread->fresh()->views_count);
    }

    public function test_posts_are_rendered_safely_and_mentions_link_to_members(): void
    {
        Notification::fake();
        $mentioned = $this->member('fixture_friend');
        $thread = $this->startThread($this->member('fixture_author'), body: 'Hi @fixture_friend and @nobody_here <script>alert(1)</script> [x](javascript:alert(1)) ![pic](https://tracker.example/p.png)');

        $this->get($thread->url())->assertOk()
            ->assertSee(route('community.members.show', 'fixture_friend'), false)
            ->assertDontSee(route('community.members.show', 'nobody_here'), false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('href="javascript:', false)
            ->assertDontSee('<img src="https://tracker.example', false);

        Notification::assertSentTo($mentioned, MemberNotification::class, fn ($n) => $n->type === 'forum_mention');
    }

    public function test_posting_needs_a_username_and_a_verified_email(): void
    {
        $noUsername = User::factory()->create();
        $this->actingAs($noUsername)->get(route('community.threads.create'))->assertRedirect(route('member-profile.edit'));

        $unverified = MemberProfile::factory()->create(['username' => 'fixture_unverified', 'user_id' => User::factory()->unverified()])->user;
        $this->actingAs($unverified)->post(route('community.threads.store'), ['category' => 'fixture-section', 'title' => 'Fixture question title', 'body' => 'Fixture body text here.'])
            ->assertSessionHasErrors('category');
        $this->assertSame(0, ForumThread::query()->count());
    }

    public function test_category_access_controls_who_views_and_who_posts(): void
    {
        $category = $this->section('help');
        $category->update(['view_access' => 'members', 'post_access' => 'roles', 'post_roles' => ['support']]);
        $member = $this->member('fixture_member');

        $this->get(route('community.categories.show', $category))->assertNotFound();
        $this->get(route('community.index'))->assertDontSee('Suggestions');
        $this->actingAs($member)->get(route('community.categories.show', $category))->assertOk();
        $this->actingAs($member)->post(route('community.threads.store'), ['category' => 'help', 'title' => 'Fixture suggestion title', 'body' => 'Fixture body text here.'])
            ->assertSessionHasErrors('category');

        $support = $this->staff('support');
        MemberProfile::factory()->create(['user_id' => $support->id, 'username' => 'fixture_support']);
        $this->startThread($support, slug: 'help');
        $this->assertSame(1, $category->fresh()->threads_count);
    }

    public function test_helpful_votes_toggle_and_the_author_can_accept_an_answer(): void
    {
        Notification::fake();
        $author = $this->member('fixture_author');
        $helper = $this->member('fixture_helper');
        $thread = $this->startThread($author);
        $this->actingAs($helper)->post(route('community.posts.store', $thread), ['body' => 'Fixture answer.']);
        $reply = ForumPost::query()->where('is_first', false)->firstOrFail();

        $this->actingAs($author)->post(route('community.posts.helpful', $reply));
        $this->assertSame(1, $reply->fresh()->helpful_count);
        $this->actingAs($author)->post(route('community.posts.helpful', $reply));
        $this->assertSame(0, $reply->fresh()->helpful_count);
        $this->actingAs($helper)->post(route('community.posts.helpful', $reply))->assertStatus(422); // not your own

        $this->actingAs($helper)->post(route('community.posts.accept', $reply))->assertForbidden();
        $this->actingAs($author)->post(route('community.posts.accept', $reply))->assertRedirect();
        $this->assertSame($reply->id, $thread->fresh()->accepted_post_id);
        Notification::assertSentTo($helper, MemberNotification::class, fn ($n) => $n->type === 'forum_answer');
    }

    public function test_members_edit_within_the_window_and_delete_their_own_posts_only(): void
    {
        $author = $this->member('fixture_author');
        $other = $this->member('fixture_other');
        $thread = $this->startThread($author);
        $first = $thread->firstPost;

        $this->actingAs($other)->put(route('community.posts.update', $first), ['title' => 'Fixture changed title', 'body' => 'Changed.'])->assertForbidden();
        $this->actingAs($author)->put(route('community.posts.update', $first), ['title' => 'Fixture changed title', 'body' => 'Changed body.'])->assertRedirect();
        $this->assertSame('Fixture Changed Title', $thread->fresh()->title);
        $this->assertNotNull($first->fresh()->edited_at);

        app(SettingsService::class)->update(['community.edit_minutes' => 1], $author);
        $this->travel(5)->minutes();
        $this->actingAs($author)->get(route('community.posts.edit', $first))->assertForbidden();

        // With a reply, the author can no longer delete the whole thread; a moderator can.
        $this->actingAs($other)->post(route('community.posts.store', $thread), ['body' => 'Fixture reply.']);
        $this->actingAs($author)->delete(route('community.posts.destroy', $first))->assertForbidden();
        $this->actingAsStaff($this->staff('owner'))->delete(route('community.posts.destroy', $first))->assertRedirect();
        $this->assertSoftDeleted($thread);
        $this->assertSame(0, $this->section()->threads_count);
        $this->get($thread->url())->assertNotFound();
    }

    public function test_moderators_pin_lock_and_move_threads_and_locked_threads_refuse_replies(): void
    {
        $author = $this->member('fixture_author');
        $thread = $this->startThread($author);
        $moderator = $this->staff('support');

        $this->actingAs($author)->patch(route('community.threads.moderate', $thread), ['is_locked' => 1])->assertForbidden();
        $this->actingAsStaff($moderator)->patch(route('community.threads.moderate', $thread), ['is_locked' => 1, 'is_pinned' => 1]);
        $this->assertTrue($thread->fresh()->is_locked);
        $this->actingAs($author)->post(route('community.posts.store', $thread), ['body' => 'Too late.'])->assertForbidden();

        $target = $this->section('fixture-other');
        $this->actingAsStaff($moderator)->patch(route('community.threads.moderate', $thread), ['category_id' => $target->id]);
        $this->assertSame(1, $target->fresh()->threads_count);
        $this->assertSame(0, $this->section()->threads_count);

        // A main category with sections is a greyed-out heading in the list, and a move into it is refused.
        $main = $target->parent;
        $this->actingAsStaff($moderator)->get($thread->fresh()->url())->assertOk()
            ->assertSee('<optgroup label="'.e($main->localized('title')).'">', false)
            ->assertDontSee('<option value="'.$main->id.'"', false);
        $this->actingAsStaff($moderator)->patch(route('community.threads.moderate', $thread), ['category_id' => $main->id])
            ->assertSessionHasErrors('category_id');
        $this->assertSame($target->id, $thread->fresh()->category_id);
    }

    public function test_reports_reach_moderators_who_remove_the_post(): void
    {
        $author = $this->member('fixture_author');
        $thread = $this->startThread($author);
        $reporter = $this->member('fixture_reporter');
        $this->actingAs($reporter)->post(route('community.posts.store', $thread), ['body' => 'Fixture reply.']);
        $this->actingAs($author)->post(route('community.posts.store', $thread), ['body' => 'Fixture spam reply.']);
        $spam = ForumPost::query()->latest('id')->firstOrFail();

        $this->actingAs($reporter)->post(route('community.posts.report', $spam), ['reason' => 'spam'])->assertRedirect();
        $report = ForumReport::query()->sole();

        $owner = $this->staff('owner');
        $this->actingAsStaff($owner)->get(route('admin.forums.reports'))->assertOk()->assertSee('Fixture spam reply.');
        $this->actingAsStaff($owner)->post(route('admin.forums.reports.resolve', $report), ['resolution' => 'removed'])->assertRedirect();

        $this->assertSoftDeleted($spam);
        $this->assertSame(1, $thread->fresh()->replies_count);
        $this->assertNotNull($report->fresh()->resolved_at);
    }

    public function test_search_finds_threads_by_title_and_post_text_in_visible_categories(): void
    {
        $author = $this->member('fixture_author');
        $this->startThread($author, title: 'Fixture billing score question');
        $this->startThread($author, title: 'Another fixture thread', body: 'The invoice fixture detail.', slug: 'fixture-other');

        $this->get(route('community.search', ['q' => 'billing']))->assertOk()->assertSee('Fixture Billing Score Question')->assertDontSee('Another Fixture Thread');
        $this->get(route('community.search', ['q' => 'invoice']))->assertSee('Another Fixture Thread');
    }

    public function test_admins_manage_categories_with_access_and_cannot_delete_non_empty_ones(): void
    {
        $owner = $this->staff('owner');

        $this->actingAsStaff($owner)->post(route('admin.forums.store'), [
            'title' => ['en' => 'Fixture graduates', 'ar' => 'خريجون تجريبي'],
            'slug' => 'fixture-graduates',
            'parent_id' => $this->section('fixture-main')->id,
            'icon' => 'award',
            'sort_order' => 5,
            'view_access' => 'roles',
            'view_roles' => ['support'],
            'post_access' => 'members',
        ])->assertRedirect(route('admin.forums.index'));

        $category = ForumCategory::query()->where('slug', 'fixture-graduates')->firstOrFail();
        $this->assertSame(['support'], $category->view_roles);
        $this->actingAs($this->member('fixture_member'))->get(route('community.categories.show', $category))->assertForbidden();

        $this->startThread($this->member('fixture_author'));
        $this->actingAsStaff($owner)->delete(route('admin.forums.destroy', $this->section()))->assertSessionHas('status', 'not-empty');
        $this->actingAsStaff($owner)->delete(route('admin.forums.destroy', $category))->assertSessionHas('status', 'deleted');

        $this->actingAsStaff($this->staff('support'))->get(route('admin.forums.index'))->assertForbidden();
    }

    public function test_a_category_can_ask_for_a_country_prefix_shown_with_its_code(): void
    {
        $owner = $this->staff('owner');
        $section = $this->section();
        $this->actingAsStaff($owner)->put(route('admin.forums.update', $section), [
            'title' => $section->title, 'slug' => $section->slug, 'sort_order' => 0, 'parent_id' => $section->parent_id,
            'view_access' => 'public', 'post_access' => 'members', 'prefix_type' => 'country', 'prefix_required' => '1',
        ])->assertRedirect(route('admin.forums.index'));
        $author = $this->member('fixture_author');

        $this->actingAs($author)->post(route('community.threads.store'), ['category' => 'fixture-section', 'title' => 'Fixture hello from abroad', 'body' => 'Fixture body for the question.'])
            ->assertSessionHasErrors('prefix');
        $this->actingAs($author)->post(route('community.threads.store'), ['category' => 'fixture-section', 'prefix' => 'XX', 'title' => 'Fixture hello from abroad', 'body' => 'Fixture body for the question.'])
            ->assertSessionHasErrors('prefix');
        $this->actingAs($author)->post(route('community.threads.store'), ['category' => 'fixture-section', 'prefix' => 'GB', 'title' => 'Fixture hello from abroad', 'body' => 'Fixture body for the question.'])
            ->assertRedirect();

        $thread = ForumThread::query()->latest('id')->firstOrFail();
        $this->assertSame('GB', $thread->prefix);
        $this->get(route('community.categories.show', $section))->assertSee('data-test="thread-prefix-chip"', false)->assertSee('GB')->assertSee('United Kingdom');
    }

    public function test_a_category_can_offer_its_own_prefix_labels(): void
    {
        $owner = $this->staff('owner');
        $section = $this->section();
        $this->actingAsStaff($owner)->put(route('admin.forums.update', $section), [
            'title' => $section->title, 'slug' => $section->slug, 'sort_order' => 0, 'parent_id' => $section->parent_id,
            'view_access' => 'public', 'post_access' => 'members', 'prefix_type' => 'list', 'prefix_list' => 'Question | سؤال
Tip | نصيحة',
        ])->assertRedirect(route('admin.forums.index'));
        $this->assertSame([['key' => 'question', 'en' => 'Question', 'ar' => 'سؤال'], ['key' => 'tip', 'en' => 'Tip', 'ar' => 'نصيحة']], $section->refresh()->prefixes);

        $this->actingAs($this->member('fixture_author'))->post(route('community.threads.store'), ['category' => 'fixture-section', 'prefix' => 'tip', 'title' => 'Fixture tip about the product', 'body' => 'Fixture body for the question.'])->assertRedirect();
        $thread = ForumThread::query()->latest('id')->firstOrFail();
        $this->withSession(['locale' => 'ar'])->get($thread->url())->assertSee('نصيحة');
    }

    public function test_the_editor_preview_renders_markdown_safely_for_members_only(): void
    {
        $this->postJson(route('community.preview'), ['body' => '**bold**'])->assertUnauthorized();

        $this->actingAs($this->member('fixture_author'))->postJson(route('community.preview'), ['body' => '**bold** ~~gone~~ <script>alert(1)</script>'])
            ->assertOk()
            ->assertJsonPath('html', fn (string $html) => str_contains($html, '<strong>bold</strong>') && str_contains($html, '<del>gone</del>') && ! str_contains($html, '<script>'));
    }

    public function test_threads_go_in_sections_not_in_a_main_category_that_groups_them(): void
    {
        $author = $this->member('fixture_author');

        $this->actingAs($author)->get(route('community.threads.create'))->assertOk()
            ->assertSee('value="fixture-section"', false)
            ->assertDontSee('value="fixture-main"', false);
        $this->actingAs($author)->post(route('community.threads.store'), ['category' => 'fixture-main', 'title' => 'Fixture question about the product', 'body' => 'Fixture body for the question.'])
            ->assertSessionHasErrors('category');
    }

    public function test_the_community_can_be_switched_off(): void
    {
        $support = route('community.categories.show', 'help');
        $this->get(route('help'))->assertSee($support, false);
        $this->get(route('contact'))->assertSee($support, false);

        app(SettingsService::class)->update(['community.enabled' => false], User::factory()->create());

        $this->get(route('community.index'))->assertNotFound();
        // No page, menu or button leads to it any more.
        foreach (['home', 'about', 'help', 'contact', 'pricing'] as $page) {
            $html = $this->get(route($page))->assertOk()->getContent();
            $this->assertStringNotContainsString('href="'.route('community.index'), $html, "a community link on {$page}");
        }
        $this->get(route('home'))->assertDontSee('data-test="help-card-community"', false);
        $this->assertNull($this->appBootstrap()['urls']['community']);
        $this->assertStringNotContainsString('<loc>'.route('community.index').'</loc>', $this->get(route('sitemap'))->getContent());

        // Member profiles are part of it.
        $member = $this->member('fixture_member');
        $this->get(route('community.members.show', 'fixture_member'))->assertNotFound();
        $this->actingAs($member)->post(route('community.members.comment', 'fixture_member'), ['body' => 'Fixture comment'])->assertNotFound();
        auth()->logout();

        // Moderators can still open it.
        $this->actingAsStaff($this->staff('support'))->get(route('community.index'))->assertOk();
    }

    /** @return array<string, mixed> */
    private function appBootstrap(): array
    {
        preg_match('/data-bootstrap="([^"]+)"/', $this->get('/app')->getContent(), $match);

        return json_decode(html_entity_decode($match[1]), true);
    }
}
