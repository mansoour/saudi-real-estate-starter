<?php

namespace Tests\Feature\Admin;

use App\Models\BlogIdea;
use App\Models\Post;
use App\Models\SocialPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsStaff;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

class BlogIdeasTest extends TestCase
{
    use ActsAsStaff, FakesGemini, RefreshDatabase;

    /** A whole article as Gemini answers it, in Arabic or English. */
    private function article(string $title): array
    {
        return [
            'title' => $title, 'focus_keyword' => $title, 'keywords' => ['fixture one', 'fixture two'],
            'meta_description' => str_repeat('وصف تجريبي ', 12), 'excerpt' => 'ملخص تجريبي.',
            'sections' => [
                ['heading' => '', 'body' => 'مقدمة المقال.'],
                ['heading' => 'الشروط', 'body' => '- شرط أول'],
                ['heading' => 'طريقة التقديم', 'body' => 'التقديم عبر منصة قبول.'],
                ['heading' => 'خطّط مع Real Estate', 'body' => 'خطّط لأسبوعك مع Real Estate.'],
            ],
            'faq' => [['question' => 'متى يُغلق؟', 'answer' => 'في الموعد المذكور.']],
        ];
    }

    public function test_an_unusable_ai_answer_leaves_the_idea_unwritten_with_the_reason(): void
    {
        $this->fakeGemini();
        $idea = BlogIdea::factory()->create(['label' => 'كيف تختار تخصصك؟', 'notes' => 'للطلاب الجدد']);
        $this->geminiAnswers(['title' => '', 'sections' => []]);

        $this->actingAsStaff($this->staff('owner'))->post(route('admin.blog.ideas.write', $idea));

        $this->assertSame(['failed', 'no_answer', null], [$idea->refresh()->status, $idea->error, $idea->post_id]);
        $this->assertSame(0, Post::query()->where('source', 'idea')->count());
    }

    public function test_staff_add_their_own_ideas_and_set_ideas_aside_together(): void
    {
        $owner = $this->staff('owner');
        $this->actingAsStaff($owner)->post(route('admin.blog.ideas.store'), ['label' => 'دليل السكن للمبتعثين', 'notes' => 'للمبتعثين الجدد'])
            ->assertSessionHas('status', 'blog-idea-added');
        $own = BlogIdea::query()->where('kind', 'custom')->sole();
        $other = BlogIdea::factory()->create();

        $this->actingAsStaff($owner)->post(route('admin.blog.ideas.bulk'), ['action' => 'dismiss', 'ids' => [$own->id, $other->id]]);
        $this->assertSame(['dismissed', 'dismissed'], [$own->refresh()->status, $other->refresh()->status]);

        $this->actingAsStaff($owner)->put(route('admin.blog.ideas.update', $own), ['status' => 'idea']);
        $this->assertSame('idea', $own->refresh()->status);
    }

    public function test_any_blog_post_becomes_one_studio_idea(): void
    {
        $owner = $this->staff('owner');
        $arabic = Post::query()->create(['locale' => 'ar', 'slug' => 'fixture-old-post', 'title' => 'مقال قديم', 'body' => 'نص.', 'status' => 'published', 'published_at' => now()->subYear()]);
        $english = Post::query()->create(['locale' => 'en', 'translation_of_id' => $arabic->id, 'slug' => 'fixture-old-post', 'title' => 'An Old Post', 'body' => 'Text.', 'status' => 'published', 'published_at' => now()->subYear()]);

        $this->actingAsStaff($owner)->post(route('admin.studio.from-post', $arabic))->assertRedirect(route('admin.studio.index', ['kind' => 'blog_post']));
        $this->actingAsStaff($owner)->post(route('admin.studio.from-post', $english));

        $this->assertSame([$arabic->id], SocialPost::query()->where('kind', 'blog_post')->pluck('source_id')->all());
        $this->actingAsStaff($owner)->get(route('admin.blog.index'))->assertOk()->assertSee(route('admin.studio.from-post', $arabic), false);
    }

    public function test_only_staff_who_manage_the_blog_see_article_ideas(): void
    {
        $this->actingAsStaff($this->staff('support'))->get(route('admin.blog.ideas.index'))->assertForbidden();
        $this->actingAsStaff($this->staff('owner'))->get(route('admin.blog.ideas.index'))->assertOk()->assertSee(__('blog_ideas.find'));
    }
}
