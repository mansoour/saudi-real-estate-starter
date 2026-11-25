<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxiesTest extends TestCase
{
    public function test_the_visitors_address_is_taken_from_cloudflare_only(): void
    {
        Route::get('/_fixture-ip', fn () => request()->ip())->middleware('web');

        // Through Cloudflare: the visitor named in X-Forwarded-For.
        $this->withServerVariables(['REMOTE_ADDR' => '172.64.10.20'])->withHeader('X-Forwarded-For', '203.0.113.9')
            ->get('/_fixture-ip')->assertSeeText('203.0.113.9');

        // Straight to the server: the header is ignored, so it cannot be spoofed.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->withHeader('X-Forwarded-For', '203.0.113.9')
            ->get('/_fixture-ip')->assertSeeText('198.51.100.7');
    }
}
