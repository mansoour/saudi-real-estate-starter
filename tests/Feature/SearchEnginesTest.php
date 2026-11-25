<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SearchEnginesTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array<string, mixed>> */
    private function structuredData(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $blocks);

        return array_map(fn (string $json) => json_decode($json, true), $blocks[1]);
    }

    public function test_www_is_sent_to_the_main_address_and_forms_keep_their_method(): void
    {
        $main = rtrim(config('app.url'), '/');
        $www = 'www.'.parse_url($main, PHP_URL_HOST);

        $this->get('http://'.$www.'/pricing?lang=en')->assertStatus(301)->assertRedirect($main.'/pricing?lang=en');
        $this->post('http://'.$www.'/contact')->assertStatus(308)->assertRedirect($main.'/contact');
        $this->get($main.'/pricing')->assertOk();
    }

    public function test_a_page_without_its_own_description_is_described_by_its_intro(): void
    {
        $this->get('/newsletter')->assertOk()
            ->assertSee('<meta name="description" content="'.e(Str::limit(__('public.newsletter.intro'), 160, '…', preserveWords: true)).'">', false);
        // Sign-in and sign-up are described by their subheading.
        $this->get('/login')->assertOk()
            ->assertSee('<meta name="description" content="'.e(Str::limit(__('auth.login.subheading'), 160, '…', preserveWords: true)).'">', false);
        $this->get('/register')->assertOk()
            ->assertSee('<meta name="description" content="'.e(Str::limit(__('auth.register.subheading'), 160, '…', preserveWords: true)).'">', false);
        // A page with its own description keeps it, once.
        $this->assertSame(1, substr_count($this->get('/')->getContent(), '<meta name="description"'));
    }
}
