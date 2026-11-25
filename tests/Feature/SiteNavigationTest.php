<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteNavigationTest extends TestCase
{
    use RefreshDatabase;

    /** The site header's sections, in order. */
    private function sections(): array
    {
        return [__('ui.nav.about'), __('ui.nav.community'), __('ui.nav.pricing'), __('ui.nav.help')];
    }

    public function test_public_sign_in_and_account_pages_share_one_menu(): void
    {
        foreach (['/', '/pricing', '/login', '/register'] as $page) {
            $this->get($page)->assertOk()->assertSeeInOrder($this->sections());
        }

        $this->actingAs(User::factory()->create())->get(route('profile.edit'))->assertOk()->assertSeeInOrder($this->sections());
    }

    public function test_the_app_receives_every_site_section_for_its_header(): void
    {
        $this->get('/app/universities')->assertOk()
            ->assertSee(route('about'), false)
            ->assertSee(route('pricing'), false)
            ->assertSee(route('community.index'), false)
            ->assertSee(route('help'), false);
    }
}
