<?php

namespace Tests\Feature;

use App\Models\Post;
use Database\Seeders\BlogPostsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BlogPostsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_publishes_eleven_arabic_articles_with_covers_once(): void
    {
        Storage::fake(Post::DISK);

        $this->seed(BlogPostsSeeder::class);
        $this->seed(BlogPostsSeeder::class);

        $posts = Post::query()->get();
        $this->assertCount(11, $posts);
        $posts->each(function (Post $post): void {
            $this->assertSame('ar', $post->locale);
            $this->assertSame('published', $post->status);
            Storage::disk(Post::DISK)->assertExists($post->cover_path);
        });
        $this->get($posts->first()->url())->assertOk()->assertSee($posts->first()->title);
    }
}
