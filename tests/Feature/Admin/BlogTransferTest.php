<?php

namespace Tests\Feature\Admin;

use App\Models\BlogCategory;
use App\Models\Post;
use App\Models\User;
use App\Services\Blog\PostTransfer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;
use ZipArchive;

class BlogTransferTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function blogPost(array $overrides = []): Post
    {
        return Post::query()->create([
            'locale' => 'ar', 'category_id' => BlogCategory::query()->where('slug', 'articles')->value('id'), 'slug' => 'fixture-original',
            'title' => 'مقال تجريبي', 'body' => 'نص تجريبي.', 'status' => 'published', 'published_at' => now()->subDay(), 'source' => 'manual',
            ...$overrides,
        ]);
    }

    /** The posts written "elsewhere": exported, then removed from this site, as if moving to a fresh one. */
    private function bundleFromElsewhere(): UploadedFile
    {
        Storage::fake('media');
        $section = BlogCategory::query()->create(['slug' => 'fixture-section', 'name' => ['ar' => 'قسم تجريبي', 'en' => 'Fixture Section'], 'sort_order' => 9]);
        Storage::disk('media')->put('blog/cover.png', (string) file_get_contents(base_path('public/images/share/share.png')));
        $original = $this->blogPost(['category_id' => $section->id, 'cover_path' => 'blog/cover.png', 'body' => 'See [the guide](http://writer.test/blog/guide).']);
        $this->blogPost(['locale' => 'en', 'slug' => 'fixture-translation', 'title' => 'Fixture translation', 'translation_of_id' => $original->id, 'status' => 'draft', 'published_at' => null, 'category_id' => $section->id]);

        $path = app(PostTransfer::class)->export(Post::query()->get());

        // Written on another site: its links point there.
        $zip = new ZipArchive;
        $zip->open($path);
        $bundle = json_decode((string) $zip->getFromName('posts.json'), true);
        $zip->addFromString('posts.json', (string) json_encode(['origin' => 'http://writer.test'] + $bundle));
        $zip->close();

        Post::query()->get()->each(fn (Post $post) => $post->delete());
        $section->delete();

        return new UploadedFile($path, 'posts.zip', 'application/zip', null, true);
    }

    public function test_posts_moved_from_another_site_arrive_with_their_section_cover_and_translation(): void
    {
        $file = $this->bundleFromElsewhere();

        $this->actingAsStaff($this->staff())->post(route('admin.blog.transfer.import'), ['file' => $file])
            ->assertRedirect(route('admin.blog.transfer'))
            ->assertSessionHas('import_result', fn (array $result) => count($result['created']) === 2 && $result['skipped'] === []);

        $original = Post::query()->where('slug', 'fixture-original')->sole();
        $translation = Post::query()->where('slug', 'fixture-translation')->sole();
        $this->assertSame('published', $original->status);
        $this->assertSame('draft', $translation->status);
        $this->assertSame($original->id, $translation->translation_of_id);
        $this->assertSame('fixture-section', $original->category->slug);
        $this->assertSame('Fixture Section', $original->category->localized('name', 'en'));
        $this->assertNotNull($original->cover_path);
        Storage::disk('media')->assertExists($original->cover_path);
        $this->assertStringContainsString('('.url('/blog/guide').')', $original->body);
    }

    public function test_published_posts_on_this_site_are_never_changed_and_drafts_only_when_asked(): void
    {
        $file = $this->bundleFromElsewhere();
        $published = $this->blogPost(['title' => 'نسخة الموقع المنشورة']);
        $draft = $this->blogPost(['locale' => 'en', 'slug' => 'fixture-translation', 'title' => 'Draft Here', 'status' => 'draft', 'published_at' => null]);
        $staff = $this->staff();

        $this->actingAsStaff($staff)->post(route('admin.blog.transfer.import'), ['file' => $file])
            ->assertSessionHas('import_result', fn (array $result) => $result['created'] === [] && count($result['skipped']) === 2);
        $this->assertSame('Draft Here', $draft->fresh()->title);

        $this->actingAsStaff($staff)->post(route('admin.blog.transfer.import'), ['file' => new UploadedFile($file->getPathname(), 'posts.zip', 'application/zip', null, true), 'update_drafts' => '1'])
            ->assertSessionHas('import_result', fn (array $result) => $result['updated'] === ['Fixture Translation'] && count($result['skipped']) === 1);

        $this->assertSame('نسخة الموقع المنشورة', $published->fresh()->title);
        $this->assertSame('Fixture Translation', $draft->fresh()->title);
        $this->assertSame($published->id, $draft->fresh()->translation_of_id);
    }

    public function test_a_file_that_is_not_a_posts_bundle_is_refused(): void
    {
        $this->actingAsStaff($this->staff())->post(route('admin.blog.transfer.import'), ['file' => UploadedFile::fake()->createWithContent('posts.zip', 'not a zip')])
            ->assertSessionHasErrors('file');
        $this->assertSame(0, Post::query()->count());
    }

    public function test_staff_download_chosen_posts_and_members_cannot(): void
    {
        $post = $this->blogPost();
        $staff = $this->staff();

        $this->actingAsStaff($staff)->get(route('admin.blog.transfer'))->assertOk()->assertSee(__('admin.blog.transfer.which_published', ['count' => 1]));
        $response = $this->actingAsStaff($staff)->post(route('admin.blog.transfer.export'), ['ids' => [$post->id]])->assertOk();
        $this->assertStringContainsString('attachment; filename=saas-blog-', (string) $response->headers->get('Content-Disposition'));

        $this->actingAs(User::factory()->create())->get(route('admin.blog.transfer'))->assertForbidden();
        $this->actingAs(User::factory()->create())->post(route('admin.blog.transfer.export'))->assertForbidden();
    }
}
