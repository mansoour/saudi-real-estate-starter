<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ErrorEnvelopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_requests_get_a_stable_code(): void
    {
        $this->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertExactJson(['error' => [
                'code' => 'unauthenticated',
                'message' => __('errors.unauthenticated', [], 'en'),
                'params' => [],
            ]]);
    }

    public function test_the_message_follows_the_client_locale_header_while_the_code_stays_the_same(): void
    {
        $this->withHeader('X-Locale', 'ar')
            ->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated')
            ->assertJsonPath('error.message', __('errors.unauthenticated', [], 'ar'));
    }

    public function test_an_unknown_locale_header_falls_back_to_english(): void
    {
        $this->withHeader('X-Locale', 'xx')
            ->getJson('/api/v1/me')
            ->assertJsonPath('error.message', __('errors.unauthenticated', [], 'en'));
    }

    public function test_unsupported_methods_use_the_envelope(): void
    {
        $this->deleteJson('/api/v1/catalogs/en')
            ->assertStatus(405)
            ->assertJsonPath('error.code', 'method_not_allowed');
    }

    public function test_validation_failures_list_rule_codes_per_field(): void
    {
        $this->putJson('/api/v1/locale', ['locale' => 'xx'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonPath('error.fields.locale.0.code', 'in')
            ->assertJsonStructure(['error' => ['fields' => ['locale' => [['code', 'params', 'message']]]]]);
    }
}
