<?php

namespace Tests\Feature\Admin;

use App\Models\Post;
use App\Services\Blog\CoverStudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class BlogCoverStudioTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake(Post::DISK);
    }

    private function latestToken(): string
    {
        return app(CoverStudio::class)->recent()[0]['token'];
    }

    public function test_staff_design_a_cover_from_a_picture_and_an_uploaded_logo_and_download_it(): void
    {
        $staff = $this->staff('owner');

        $this->actingAsStaff($staff)->post(route('admin.blog.cover-studio.store'), [
            'photo' => UploadedFile::fake()->image('campus.jpg', 1200, 800),
            'logo_source' => 'upload',
            'logo' => UploadedFile::fake()->image('logo.png', 300, 100),
            'locale' => 'ar',
        ])->assertRedirect(route('admin.blog.cover-studio.index', ['cover' => $token = $this->latestToken()]));

        // The new cover is shown from the address, whatever else used the session meanwhile.
        $this->actingAsStaff($staff)->get(route('admin.blog.cover-studio.index', ['cover' => $token]))->assertOk()
            ->assertSee('data-test="cover-preview"', false)
            ->assertSee(route('admin.blog.cover-studio.file', [$token, 'cover', 'download' => 1]));

        // The blog size as WebP by default.
        $cover = $this->actingAsStaff($staff)->get(route('admin.blog.cover-studio.file', [$token, 'cover']))->assertOk()->streamedContent();
        $this->assertSame([1672, 941, IMAGETYPE_WEBP], array_slice(getimagesizefromstring($cover), 0, 3));
        $this->actingAsStaff($staff)->get(route('admin.blog.cover-studio.file', [$token, 'cover', 'download' => 1]))->assertDownload();
        $this->actingAsStaff($staff)->get(route('admin.blog.cover-studio.file', [$token, 'logo']))->assertOk();
    }

    public function test_a_cover_becomes_a_posts_cover_and_stays_after_the_studio_deletes_its_files(): void
    {
        $staff = $this->staff('owner');
        $post = Post::query()->create(['locale' => 'en', 'slug' => 'fixture-cover-post', 'title' => 'Fixture Cover Post', 'body' => 'Text.', 'status' => 'draft', 'cover_path' => 'blog/old.webp']);
        Storage::disk(Post::DISK)->put('blog/old.webp', 'old');
        $this->actingAsStaff($staff)->post(route('admin.blog.cover-studio.store'), ['photo' => UploadedFile::fake()->image('campus.jpg', 1200, 800), 'logo_source' => 'none', 'locale' => 'ar']);
        $token = $this->latestToken();

        $this->actingAsStaff($staff)->get(route('admin.blog.cover-studio.index', ['cover' => $token]))->assertSee('data-test="cover-use"', false)->assertSee($post->title);
        $this->actingAsStaff($staff)->post(route('admin.blog.cover-studio.use', $token), ['post_id' => $post->id])
            ->assertRedirect(route('admin.blog.cover-studio.index', ['cover' => $token]))->assertSessionHas('status', 'cover-used');

        $post->refresh();
        $this->assertStringStartsWith('blog/', $post->cover_path);
        $this->assertStringEndsWith('.webp', $post->cover_path);
        $this->assertSame($post->title, $post->cover_alt);
        Storage::disk(Post::DISK)->assertMissing('blog/old.webp');

        app(CoverStudio::class)->delete($token);
        Storage::disk(Post::DISK)->assertExists($post->cover_path);
        $this->actingAsStaff($staff)->post(route('admin.blog.cover-studio.use', $token), ['post_id' => $post->id])->assertSessionHasErrors('post_id');
    }

    public function test_the_format_sets_the_size_and_file_type_of_new_covers(): void
    {
        $staff = $this->staff('owner');
        $this->actingAsStaff($staff)->put(route('admin.blog.cover-studio.settings'), ['size' => 'square', 'format' => 'png', 'keep_hours' => 6])->assertSessionHasNoErrors();
        $this->actingAsStaff($staff)->put(route('admin.blog.cover-studio.settings'), ['size' => 'poster', 'format' => 'gif', 'keep_hours' => 999])
            ->assertSessionHasErrors(['size', 'format', 'keep_hours']);

        $this->actingAsStaff($staff)->post(route('admin.blog.cover-studio.store'), ['photo' => UploadedFile::fake()->image('campus.png', 1000, 1000), 'logo_source' => 'none', 'locale' => 'en']);
        $cover = $this->actingAsStaff($staff)->get(route('admin.blog.cover-studio.file', [$this->latestToken(), 'cover']))->streamedContent();

        $this->assertSame([1080, 1080, IMAGETYPE_PNG], array_slice(getimagesizefromstring($cover), 0, 3));
    }

    public function test_uploads_and_covers_are_deleted_when_their_time_is_up(): void
    {
        $staff = $this->staff('owner');
        $this->actingAsStaff($staff)->put(route('admin.blog.cover-studio.settings'), ['size' => 'blog', 'format' => 'webp', 'keep_hours' => 1]);
        $this->actingAsStaff($staff)->post(route('admin.blog.cover-studio.store'), ['photo' => UploadedFile::fake()->image('campus.jpg', 1200, 800), 'logo_source' => 'none', 'locale' => 'ar']);
        $token = $this->latestToken();
        Storage::disk('local')->assertExists(CoverStudio::FOLDER.'/'.$token.'/cover.webp');

        $this->travel(61)->minutes();
        $this->actingAsStaff($staff)->get(route('admin.blog.cover-studio.file', [$token, 'cover']))->assertNotFound();
        $this->assertSame(1, app(CoverStudio::class)->prune());
        Storage::disk('local')->assertMissing(CoverStudio::FOLDER.'/'.$token);
    }

    public function test_pictures_must_be_large_enough_only_blog_staff_use_the_studio_and_the_old_address_leads_there(): void
    {
        $this->actingAsStaff($this->staff('owner'))->post(route('admin.blog.cover-studio.store'), [
            'photo' => UploadedFile::fake()->image('tiny.jpg', 200, 100), 'logo_source' => 'none', 'locale' => 'ar',
        ])->assertSessionHasErrors('photo');

        $this->actingAsStaff($this->staff('support'))->get(route('admin.blog.cover-studio.index'))->assertForbidden();
        $this->actingAsStaff($this->staff('owner'))->get('/admin/cover-studio')->assertRedirect('/admin/blog/cover-studio');
    }

    public function test_a_cover_designed_with_a_studio_template_becomes_the_posts_cover(): void
    {
        $staff = $this->staff('owner');
        $post = Post::query()->create(['locale' => 'ar', 'slug' => 'fixture-cover-template', 'title' => 'دليل البداية التجريبي', 'excerpt' => 'ملخص تجريبي.', 'body' => 'نص.', 'status' => 'draft']);

        $this->actingAsStaff($staff)->get(route('admin.blog.cover-studio.index'))->assertOk()->assertSee(route('admin.blog.cover-studio.design'), false);
        $this->actingAsStaff($staff)->get(route('admin.blog.cover-studio.design', ['post' => $post->id]))->assertOk()
            ->assertSee('data-studio-designer', false)->assertSee('دليل البداية التجريبي')
            ->assertSee(route('admin.blog.cover-studio.design.save', $post), false)->assertSee(__('studio.design.sizes.blog'));
        $this->actingAsStaff($staff)->get(route('admin.blog.cover-studio.design'))->assertOk()->assertDontSee('data-action="save"', false);

        $this->actingAsStaff($staff)->postJson(route('admin.blog.cover-studio.design.save', $post), ['image' => UploadedFile::fake()->image('design.png', 1672, 941)])
            ->assertOk()->assertJson(['saved' => true]);

        $post->refresh();
        $this->assertStringEndsWith('.webp', (string) $post->cover_path);
        Storage::disk(Post::DISK)->assertExists($post->cover_path);
        $this->assertSame('دليل البداية التجريبي', $post->cover_alt);
        // A JPEG too (sent when the PNG is larger than the server takes); nothing else.
        $this->actingAsStaff($staff)->postJson(route('admin.blog.cover-studio.design.save', $post), ['image' => UploadedFile::fake()->image('design.jpg', 1672, 941)])->assertOk();
        $this->actingAsStaff($staff)->postJson(route('admin.blog.cover-studio.design.save', $post), ['image' => UploadedFile::fake()->create('design.pdf', 10, 'application/pdf')])->assertUnprocessable();
    }
}
