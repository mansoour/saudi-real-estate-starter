<?php

namespace Tests\Feature;

use App\Models\BlogCategory;
use App\Models\BlogComment;
use App\Models\Post;
use App\Models\User;
use App\Notifications\MemberNotification;
use App\Services\Blog\PostSeoCheck;
use App\Settings\SecretStore;
use App\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class BlogTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private function section(string $slug = 'articles'): BlogCategory
    {
        return BlogCategory::query()->where('slug', $slug)->sole();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function blogPost(array $overrides = []): Post
    {
        return Post::query()->create([
            'locale' => 'ar', 'category_id' => $this->section()->id, 'slug' => 'قبول-جامعي-في-جامعة-تجريبية',
            'title' => 'قبول جامعي في جامعة تجريبية', 'focus_keyword' => 'قبول جامعي في جامعة تجريبية',
            'meta_description' => 'وصف تجريبي لمقال قبول جامعي في جامعة تجريبية.',
            'body' => "مقدمة عن قبول جامعي في جامعة تجريبية.\n\n## الدراسة في جامعة تجريبية\n\nنص.",
            'faq' => [['question' => 'هل يوجد سؤال تجريبي؟', 'answer' => 'نعم، إجابة تجريبية.']],
            'status' => 'published', 'published_at' => now()->subDay(),
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function settings(array $values): void
    {
        app(SettingsService::class)->update($values, User::factory()->create());
    }

    public function test_only_staff_who_manage_the_blog_see_the_edit_link_on_a_post(): void
    {
        $post = $this->blogPost();
        $url = '/blog/'.rawurlencode($post->slug);

        $this->get($url)->assertOk()->assertDontSee('data-test="post-edit-link"', false);
        $this->actingAsStaff($this->staff('translator'))->get($url)->assertDontSee('data-test="post-edit-link"', false);
        $this->actingAsStaff($this->staff('owner'))->get($url)
            ->assertSee('data-test="post-edit-link"', false)->assertSee(route('admin.blog.edit', $post), false);
    }

    public function test_views_are_counted_once_per_visit_and_shown_to_everyone(): void
    {
        $post = $this->blogPost();
        $post->forceFill(['views' => 41])->save();

        $this->get('/blog/'.rawurlencode($post->slug))->assertOk()->assertSee('data-test="post-views"', false)->assertSee('42');
        $this->get('/blog/'.rawurlencode($post->slug))->assertOk();

        $this->assertSame(42, $post->fresh()->views);
        $this->get(route('blog.index'))->assertSee('data-test="post-views"', false);
    }

    public function test_the_blog_home_lists_sections_with_their_newest_posts_and_the_most_read(): void
    {
        $popular = $this->blogPost(['views' => 50]);
        $news = $this->blogPost(['slug' => 'news-fixture', 'title' => 'News fixture title', 'category_id' => $this->section('news')->id, 'published_at' => now()->subHour()]);

        $this->get(route('blog.index'))->assertOk()
            ->assertSee('data-test="blog-section"', false)
            ->assertSee('data-test="blog-popular"', false)
            ->assertSee($popular->title)->assertSee('News fixture title')
            ->assertSee('"@type":"CollectionPage"', false);
        $this->get(route('blog.category', 'news'))->assertOk()->assertSee('News fixture title');
        $this->get(route('blog.categories'))->assertOk()->assertSee('data-test="category-card"', false);
        $this->get(route('blog.posts', ['q' => 'News fixture']))->assertOk()->assertSee('News fixture title')
            ->assertSee('<meta name="robots" content="noindex, follow">', false);
        $this->get(route('blog.category', 'unknown'))->assertNotFound();

        $this->section('news')->update(['is_visible' => false]);
        $this->get(route('blog.category', 'news'))->assertNotFound();
        $this->get(route('blog.posts'))->assertDontSee('News fixture title');
        $this->assertTrue($news->fresh()->isPublished());
    }

    public function test_drafts_and_scheduled_posts_are_hidden_except_to_staff_who_preview_them_unindexed(): void
    {
        $draft = $this->blogPost(['status' => 'draft', 'published_at' => null]);
        $scheduled = $this->blogPost(['slug' => 'later', 'title' => 'Scheduled fixture', 'published_at' => now()->addDay()]);

        $this->get('/blog/'.rawurlencode($draft->slug))->assertNotFound();
        $this->get('/blog/later')->assertNotFound();
        $this->get(route('blog.posts'))->assertDontSee($draft->title)->assertDontSee('Scheduled fixture');

        $this->actingAsStaff($this->staff())->get('/blog/'.rawurlencode($draft->slug))->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('data-test="draft-preview"', false);
        $this->assertSame(0, $draft->fresh()->views);
        $this->assertSame(0, $scheduled->fresh()->views);
    }

    public function test_the_editor_preview_renders_markdown_and_escapes_html(): void
    {
        $this->actingAsStaff($this->staff())->postJson(route('admin.blog.preview'), ['body' => "## عنوان\n\n**غامق** <script>alert(1)</script>"])
            ->assertOk()
            ->assertJsonPath('html', fn (string $html) => str_contains($html, '<strong>غامق</strong>') && str_contains($html, '&lt;script&gt;') && ! str_contains($html, '<script>'));
    }

    public function test_staff_publish_unpublish_and_delete_posts_together(): void
    {
        $owner = $this->staff();
        $first = $this->blogPost(['status' => 'draft', 'published_at' => null]);
        $second = $this->blogPost(['slug' => 'second', 'status' => 'draft', 'published_at' => null]);

        $this->actingAsStaff($owner)->post(route('admin.blog.bulk'), ['action' => 'publish', 'ids' => [$first->id, $second->id]])->assertRedirect();
        $this->assertTrue($first->fresh()->isPublished());
        $this->assertTrue($second->fresh()->isPublished());

        $this->actingAsStaff($owner)->post(route('admin.blog.bulk'), ['action' => 'draft', 'ids' => [$first->id]])->assertRedirect();
        $this->assertSame('draft', $first->fresh()->status);

        $this->actingAsStaff($owner)->post(route('admin.blog.bulk'), ['action' => 'delete', 'ids' => [$first->id, $second->id]])->assertRedirect();
        $this->assertSame(0, Post::query()->count());
    }

    public function test_staff_manage_sections_in_every_language_but_cannot_delete_one_with_posts(): void
    {
        $owner = $this->staff();

        $this->actingAsStaff($owner)->post(route('admin.blog.categories.store'), [
            'slug' => 'student-life', 'name' => ['en' => 'Student life', 'ar' => 'الحياة الطلابية'],
            'description' => ['en' => 'Fixture description.', 'ar' => 'وصف تجريبي.'], 'sort_order' => 3, 'is_visible' => 1,
        ])->assertRedirect(route('admin.blog.categories.index'));
        $section = $this->section('student-life');
        $this->assertSame('الحياة الطلابية', $section->localized('name', 'ar'));

        $this->blogPost(['category_id' => $section->id]);
        $this->get(route('blog.category', 'student-life'))->assertOk()->assertSee('Student Life')->assertSee('<meta name="description" content="Fixture description.">', false);
        $this->withSession(['locale' => 'ar'])->get(route('blog.category', 'student-life'))->assertSee('<meta name="description" content="وصف تجريبي.">', false);

        $this->actingAsStaff($owner)->delete(route('admin.blog.categories.destroy', $section))->assertSessionHas('status', 'category-in-use');
        $this->assertModelExists($section);

        $empty = $this->section('guides');
        $this->actingAsStaff($owner)->delete(route('admin.blog.categories.destroy', $empty))->assertRedirect();
        $this->assertModelMissing($empty);
    }

    public function test_members_cannot_manage_the_blog(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member)->get(route('admin.blog.index'))->assertForbidden();
        $this->actingAs($member)->get(route('admin.blog.categories.index'))->assertForbidden();
        $this->actingAs($member)->get(route('admin.blog.comments.index'))->assertForbidden();
    }

    public function test_comments_open_only_when_switched_on_and_visitors_wait_for_review(): void
    {
        $post = $this->blogPost();
        $url = '/blog/'.rawurlencode($post->slug);
        $comment = ['author_name' => 'Fixture Visitor', 'author_email' => 'visitor@example.test', 'body' => 'A fixture comment.'];

        // Comments are open by default; switched off, there is no form and nothing is taken.
        $this->get($url)->assertSee('data-test="comment-form"', false);
        $this->settings(['blog.comments_enabled' => false]);
        $this->get($url)->assertDontSee('data-test="comment-form"', false);
        $this->post(route('blog.comments.store', $post), $comment)->assertNotFound();

        $this->settings(['blog.comments_enabled' => true]);
        $this->get($url)->assertSee('data-test="comment-form"', false);

        $this->post(route('blog.comments.store', $post), [...$comment, 'website' => 'spam'])->assertSessionHasErrors('website');
        $this->post(route('blog.comments.store', $post), $comment)->assertRedirect($post->url().'#comments')->assertSessionHas('comment_status', 'pending');
        $this->get($url)->assertDontSee('A fixture comment.');

        $member = User::factory()->create(['name' => 'Fixture Member']);
        $this->actingAs($member)->post(route('blog.comments.store', $post), ['body' => 'A member fixture comment.'])->assertSessionHas('comment_status', 'published');
        auth()->logout();
        $this->get($url)->assertSee('A member fixture comment.')->assertSee('Fixture Member');

        $pending = BlogComment::query()->where('status', 'pending')->sole();
        $owner = $this->staff();
        $this->actingAsStaff($owner)->get(route('admin.blog.comments.index'))->assertOk()->assertSee('A fixture comment.');
        $this->actingAsStaff($owner)->post(route('admin.blog.comments.bulk'), ['action' => 'approved', 'ids' => [$pending->id]])->assertRedirect();
        auth()->logout();
        $this->get($url)->assertSee('A fixture comment.')->assertSee('"commentCount":2', false);

        $post->update(['allow_comments' => false]);
        $this->post(route('blog.comments.store', $post), $comment)->assertNotFound();
    }

    public function test_staff_who_manage_the_blog_are_alerted_to_new_comments(): void
    {
        $owner = $this->staff();
        $this->settings(['blog.comments_enabled' => true]);
        $post = $this->blogPost();
        Notification::fake();

        $this->post(route('blog.comments.store', $post), ['author_name' => 'Fixture Visitor', 'author_email' => 'visitor@example.test', 'body' => 'A fixture comment.']);

        Notification::assertSentTo($owner, MemberNotification::class, fn (MemberNotification $notification) => $notification->type === 'staff_blog_comment'
            && $notification->url === route('admin.blog.comments.index') && $notification->params['post'] === $post->title);
    }

    public function test_comments_need_recaptcha_when_it_is_switched_on_for_them(): void
    {
        $owner = User::factory()->create();
        app(SecretStore::class)->put('recaptcha_site_key', 'fixture-site-key', $owner);
        app(SecretStore::class)->put('recaptcha_secret_key', 'fixture-secret-key', $owner);
        $this->settings(['blog.comments_enabled' => true, 'security.recaptcha_comment' => true]);
        $post = $this->blogPost();
        $comment = ['author_name' => 'Fixture Visitor', 'author_email' => 'visitor@example.test', 'body' => 'A fixture comment.'];

        $this->get('/blog/'.rawurlencode($post->slug))->assertSee('data-recaptcha="comment"', false);
        $this->post(route('blog.comments.store', $post), $comment)->assertSessionHasErrors('recaptcha_token');

        Http::fake(['www.google.com/*' => Http::response(['success' => true, 'action' => 'comment', 'score' => 0.9])]);
        $this->post(route('blog.comments.store', $post), [...$comment, 'recaptcha_token' => 'good'])->assertSessionHasNoErrors();
        $this->assertSame(1, BlogComment::query()->count());
    }

    public function test_an_english_translation_links_both_versions(): void
    {
        $arabic = $this->blogPost();
        $english = $this->blogPost(['locale' => 'en', 'slug' => 'university-admission-fixture', 'title' => 'University admission at Fixture University', 'translation_of_id' => $arabic->id]);

        $this->get('/blog/'.rawurlencode($arabic->slug))
            ->assertSee('<link rel="alternate" hreflang="en" href="'.$english->url().'">', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="'.$arabic->url().'">', false);
        $this->get('/blog/university-admission-fixture')->assertSee('<html lang="en" dir="ltr">', false);
    }

    public function test_english_post_titles_are_normalized_when_drafted_and_published(): void
    {
        $post = $this->blogPost([
            'locale' => 'en', 'status' => 'draft', 'published_at' => null,
            'slug' => 'fixture-title-casing', 'title' => "a student's guide to AI and iPhone tools",
            'meta_title' => 'ACADEMY OF ART UNIVERSITY with IELTS',
        ]);
        $this->assertSame("A Student's Guide to AI and iPhone Tools", $post->fresh()->title);
        $this->assertSame('Academy of Art University with IELTS', $post->fresh()->meta_title);

        $this->actingAsStaff($this->staff())->put(route('admin.blog.update', $post), [
            'locale' => 'en', 'category_id' => $post->category_id, 'status' => 'published',
            'slug' => $post->slug, 'title' => 'prepare your university applications with AI',
            'meta_title' => 'your IELTS application guide', 'body' => 'Fixture article body.',
        ])->assertSessionHasNoErrors();

        $post->refresh();
        $this->assertSame('Prepare Your University Applications with AI', $post->title);
        $this->assertSame('Your IELTS Application Guide', $post->meta_title);
        $this->assertSame('fixture-title-casing', $post->slug);
        $this->assertTrue($post->isPublished());
    }

    public function test_category_names_normalize_english_without_changing_arabic_or_descriptions(): void
    {
        $category = $this->section();
        $category->update([
            'name' => ['en' => "a student's guide to IELTS", 'ar' => 'دليل الطالب'],
            'description' => ['en' => 'A sentence stays unchanged.', 'ar' => 'وصف القسم'],
        ]);

        $category->refresh();
        $this->assertSame("A Student's Guide to IELTS", $category->localized('name', 'en'));
        $this->assertSame('دليل الطالب', $category->localized('name', 'ar'));
        $this->assertSame('A sentence stays unchanged.', $category->localized('description', 'en'));
    }

    public function test_the_search_checklist_finds_a_keyword_with_an_ampersand(): void
    {
        $post = $this->blogPost(['locale' => 'en', 'slug' => 'texas-a-m-admission', 'title' => 'Texas A&M admission guide', 'focus_keyword' => 'Texas A&M admission',
            'body' => "Looking for **Texas A&M admission** facts?\n\n## Texas A&M admission steps\n\nMore on Texas A&M admission here."]);

        $checks = collect(app(PostSeoCheck::class)->run($post))->pluck('ok', 'key');

        $this->assertTrue($checks['keyword_in_intro']);
        $this->assertTrue($checks['keyword_repeated']);
    }
}
