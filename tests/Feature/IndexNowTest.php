<?php

namespace Tests\Feature;

use App\Jobs\SubmitToIndexNow;
use App\Models\Post;
use App\Services\Seo\IndexNow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IndexNowTest extends TestCase
{
    use RefreshDatabase;

    private function draft(): Post
    {
        return Post::query()->forceCreate(['locale' => 'en', 'slug' => 'fixture-post', 'title' => 'Fixture post', 'body' => 'Fixture body.', 'status' => 'draft']);
    }

    public function test_the_live_site_sends_its_own_new_pages_with_a_key_it_serves(): void
    {
        Http::fake(['api.indexnow.org/*' => Http::response('', 202)]);
        $this->app['env'] = 'production';
        $indexNow = app(IndexNow::class);
        $page = url('/blog/fixture-post');

        $this->assertTrue($indexNow->submit([$page, $page, 'https://elsewhere.example/page']));

        Http::assertSent(fn (Request $request) => $request->url() === IndexNow::ENDPOINT
            && $request['key'] === $indexNow->key() && $request['urlList'] === [$page]
            && $request['keyLocation'] === route('indexnow.key'));
        $this->get(route('indexnow.key'))->assertOk()->assertSeeText($indexNow->key());
    }

    public function test_a_local_copy_never_sends(): void
    {
        Http::fake();

        $this->assertFalse(app(IndexNow::class)->submit([url('/blog/fixture-post')]));
        Http::assertNothingSent();
    }

    public function test_publishing_a_blog_post_tells_search_engines(): void
    {
        Bus::fake([SubmitToIndexNow::class]);
        $post = $this->draft();
        Bus::assertNotDispatched(SubmitToIndexNow::class);

        $post->update(['status' => 'published', 'published_at' => now()->subMinute()]);

        Bus::assertDispatched(SubmitToIndexNow::class, fn (SubmitToIndexNow $job) => $job->urls === [$post->url()]);
    }
}
