<?php

namespace Tests\Feature;

use App\Models\MemberProfile;
use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MemberProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_set_up_their_profile_with_a_photo(): void
    {
        Storage::fake('uploads');
        $member = User::factory()->create(['name' => 'Fixture Private Name']);

        $this->actingAs($member)->patch(route('member-profile.update'), [
            'username' => 'fixture_student',
            'display_name' => 'Fixture Student',
            'bio' => 'Fixture bio text.',
            'avatar' => UploadedFile::fake()->image('me.png', 200, 200),
            'social' => ['instagram' => 'https://www.instagram.com/fixture', 'github' => 'https://github.com/fixture'],
        ])->assertRedirect(route('profile.edit'))->assertSessionHasNoErrors();

        $this->actingAs($member->fresh())->get(route('profile.edit'))->assertOk()->assertSee('fixture_student');

        $profile = $member->fresh()->memberProfile;
        Storage::disk('uploads')->assertExists($profile->avatar_path);
        $this->assertSame('Fixture Student', $member->fresh()->publicName());
        $this->assertSame('https://www.instagram.com/fixture', $profile->social_links['instagram']);
        auth()->logout();
        $this->get(route('media.avatar', $member))->assertOk();
    }

    public function test_the_profile_photo_is_used_across_the_site(): void
    {
        $member = User::factory()->create(['name' => 'Fixture Member']);
        MemberProfile::query()->forceCreate(['user_id' => $member->id, 'username' => 'fixture_member', 'avatar_path' => 'avatars/fixture.jpg']);
        $photo = $member->fresh()->avatarUrl();

        $this->assertNotNull($photo);
        $this->actingAs($member)->get(route('about'))->assertOk()->assertSee('data-test="user-menu-photo"', false)->assertSee($photo, false);
        $this->actingAs($member)->getJson('/api/v1/me')->assertJsonPath('data.avatar_url', $photo);

        // Their review shows it, unless they post it without their name.
        $review = Testimonial::query()->create(['user_id' => $member->id, 'quote' => ['en' => 'Fixture review.'], 'rating' => 5, 'show_name' => true, 'status' => 'approved', 'is_published' => true, 'consent_confirmed' => true, 'author_name' => 'Fixture Member']);
        $this->assertSame($photo, $review->photoUrl());
        $review->update(['show_name' => false]);
        $this->assertNull($review->fresh()->photoUrl());
    }

    public function test_social_links_must_belong_to_their_network(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member)->patch(route('member-profile.update'), [
            'username' => 'fixture_links',
            'social' => ['linkedin' => 'https://evil.example/linkedin.com/in/x'],
        ])->assertSessionHasErrorsIn('memberProfile', 'social.linkedin');
    }

    public function test_a_username_or_a_short_address_becomes_the_networks_full_address(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member)->patch(route('member-profile.update'), [
            'username' => 'fixture_handles',
            'social' => ['linkedin' => 'fixture-person', 'tiktok' => '@fixture', 'x' => 'x.com/fixture', 'github' => ''],
        ])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([
            'linkedin' => 'https://www.linkedin.com/in/fixture-person',
            'tiktok' => 'https://www.tiktok.com/@fixture',
            'x' => 'https://x.com/fixture',
        ], $member->fresh()->memberProfile->social_links);
        $this->actingAs($member->fresh())->get(route('profile.edit'))->assertSee('fixture-person');
    }

    public function test_the_account_page_saves_the_name_with_the_profile_and_the_old_address_leads_there(): void
    {
        $member = User::factory()->create(['name' => 'Fixture Old Name']);

        $this->actingAs($member)->get(route('member-profile.edit'))->assertRedirect(route('profile.edit').'#member-profile');
        $this->patch(route('member-profile.update'), ['name' => 'Fixture New Name', 'username' => 'fixture_renamed'])
            ->assertRedirect(route('profile.edit'))->assertSessionHasNoErrors();

        $this->assertSame('Fixture New Name', $member->fresh()->name);
        $this->patch(route('member-profile.update'), ['name' => ''])->assertSessionHasErrorsIn('memberProfile', 'name');
    }

    public function test_usernames_are_unique_and_well_formed(): void
    {
        MemberProfile::factory()->create(['username' => 'taken_name']);
        $member = User::factory()->create();

        $this->actingAs($member)->patch(route('member-profile.update'), ['username' => 'taken_name'])->assertSessionHasErrorsIn('memberProfile', 'username');
        $this->actingAs($member)->patch(route('member-profile.update'), ['username' => 'Bad Name!'])->assertSessionHasErrorsIn('memberProfile', 'username');
    }
}
