<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class FormFailureTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_form_that_fails_unexpectedly_returns_to_the_form_with_an_alert_and_the_input(): void
    {
        Route::middleware('web')->post('/fixture-failing-form', fn () => throw new RuntimeException('Fixture failure'));
        Route::middleware('web')->get('/fixture-form', fn () => view('auth.forgot-password'));

        $this->from('/fixture-form')->post('/fixture-failing-form', ['email' => 'kept@example.test', 'password' => 'never-kept'])
            ->assertRedirect('/fixture-form')
            ->assertSessionHas('form_failure', fn (array $failure) => strlen($failure['reference']) === 8)
            ->assertSessionHasInput('email', 'kept@example.test')
            ->assertSessionMissing('_old_input.password');

        $this->get('/fixture-form')->assertOk()->assertSee(__('ui.form_failure.title'))->assertSee('kept@example.test');
    }

    public function test_a_page_that_fails_while_showing_previous_input_is_shown_again_without_it_once(): void
    {
        Route::middleware('web')->get('/fixture-fragile', fn () => session()->hasOldInput() ? throw new RuntimeException('Fixture failure') : 'shown');

        $this->withSession(['_old_input' => ['field' => ['a list']]])->get('/fixture-fragile')
            ->assertRedirect('/fixture-fragile')->assertSessionHas('form_failure')->assertSessionMissing('_old_input');
        $this->get('/fixture-fragile')->assertOk()->assertSee('shown');
    }

    public function test_unexpected_errors_on_pages_show_the_branded_error_page(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/fixture-broken', fn () => throw new RuntimeException('Fixture failure'));

        $this->get('/fixture-broken')->assertStatus(500)->assertSee(__('ui.error_pages.500.title'));
    }
}
