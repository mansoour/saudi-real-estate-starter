<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/account')
            ->put('/password', [
                'current_password' => 'password',
                'password' => 'Fixture-Pass-123!',
                'password_confirmation' => 'Fixture-Pass-123!',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/account');

        $this->assertTrue(Hash::check('Fixture-Pass-123!', $user->refresh()->password));
    }

    public function test_a_changed_password_signs_out_other_sessions_but_keeps_this_one(): void
    {
        $user = User::factory()->create();
        // Another device signed in with the old password.
        $otherDevice = ['password_hash_web' => Auth::guard('web')->hashPasswordForCookie($user->password)];

        $this->actingAs($user)->from('/account')->put('/password', [
            'current_password' => 'password',
            'password' => 'Fixture-Pass-123!',
            'password_confirmation' => 'Fixture-Pass-123!',
        ])->assertSessionHasNoErrors();
        // This session carries on.
        $this->get('/account')->assertOk();

        // The other device is signed out on its next request.
        Auth::forgetGuards();
        $this->actingAs($user->refresh())->withSession($otherDevice)->get('/account')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_correct_password_must_be_provided_to_update_password(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/account')
            ->put('/password', [
                'current_password' => 'wrong-password',
                'password' => 'Fixture-Pass-123!',
                'password_confirmation' => 'Fixture-Pass-123!',
            ]);

        $response
            ->assertSessionHasErrorsIn('updatePassword', 'current_password')
            ->assertRedirect('/account');
    }
}
