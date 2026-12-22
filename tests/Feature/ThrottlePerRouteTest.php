<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThrottlePerRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_requests_on_other_routes_do_not_use_up_a_routes_own_limit(): void
    {
        $member = User::factory()->create();

        // Background requests while browsing (the presence heartbeat), more than the export allows.
        foreach (range(1, 8) as $step) {
            $this->actingAs($member)->post(route('live.ping'), ['path' => '/app']);
        }

        // The export still has its own five a minute.
        foreach (range(1, 5) as $download) {
            $this->actingAs($member)->get(route('account.export'))->assertOk();
        }
        $this->actingAs($member)->get(route('account.export'))->assertTooManyRequests();
    }
}
