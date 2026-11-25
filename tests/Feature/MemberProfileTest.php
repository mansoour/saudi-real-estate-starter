<?php

namespace Tests\Feature;

use App\Models\MemberProfile;
use App\Models\Testimonial;
use App\Models\User;
use App\Notifications\MemberNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MemberProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_set_up_their_community_profile_with_a_photo(): void
    {
        Storage::fake('uploads');
        $member = User::factory()->create(['name' => 'Fixture Private Name']);

        $this->actingAs($member)->patch(route('member-profile.update'), [
            'username' => 'fixture_student',
            'display_name' => 'Fixture Student',
            'bio' => 'Fixture bio text.',
            'study_status' => 'applying',
            'visibility' => 'public',
            'avatar' => UploadedFile::fake()->image('me.png', 200, 200),
            'social' => ['instagram' => 'https://www.instagram.com/fixture', 'github' => 'https://github.com/fixture'],
        ])->assertRedirect(route('community.members.show', 'fixture_student'))->assertSessionHasNoErrors();

        $this->actingAs($member->fresh())->get(route('community.members.show', 'fixture_student'))->assertSee('data-test="edit-profile"', false);
        $this->actingAs($member->fresh())->get(route('member-profile.edit'))->assertOk()->assertSee('fixture_student');

        $profile = $member->fresh()->memberProfile;
        Storage::disk('uploads')->assertExists($profile->avatar_path);

        // As the public sees it (the member's own account menu shows them their own name).
        auth()->logout();
        $this->get(route('community.members.show', 'fixture_student'))->assertOk()
            ->assertSee('Fixture Student')->assertSee('Fixture bio text.')
            ->assertDontSee('Fixture Private Name')->assertDontSee($member->email);
        $this->get(route('media.avatar', $member))->assertOk();
        $this->get(route('community.members.show', 'fixture_student'))->assertSee('https://www.instagram.com/fixture', false)->assertDontSee('data-test="edit-profile"', false);
    }

    public function test_the_profile_photo_is_used_across_the_site(): void
    {
        $member = User::factory()->create(['name' => 'Fixture Member']);
        MemberProfile::query()->forceCreate(['user_id' => $member->id, 'username' => 'fixture_member', 'avatar_path' => 'avatars/fixture.jpg']);
        $photo = $member->fresh()->avatarUrl();

        $this->assertNotNull($photo);
        $this->actingAs($member)->get(route('pricing'))->assertOk()->assertSee('data-test="user-menu-photo"', false)->assertSee($photo, false);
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
            'username' => 'fixture_links', 'visibility' => 'public',
            'social' => ['linkedin' => 'https://evil.example/linkedin.com/in/x'],
        ])->assertSessionHasErrorsIn('memberProfile', 'social.linkedin');
    }

    public function test_a_username_or_a_short_address_becomes_the_networks_full_address(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member)->patch(route('member-profile.update'), [
            'username' => 'fixture_handles', 'visibility' => 'public',
            'social' => ['linkedin' => 'fixture-person', 'tiktok' => '@fixture', 'x' => 'x.com/fixture', 'github' => ''],
        ])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([
            'linkedin' => 'https://www.linkedin.com/in/fixture-person',
            'tiktok' => 'https://www.tiktok.com/@fixture',
            'x' => 'https://x.com/fixture',
        ], $member->fresh()->memberProfile->social_links);
        $this->actingAs($member->fresh())->get(route('profile.edit'))->assertSee('data-test="member-profile-preview"', false);
    }

    public function test_members_comment_on_profiles_and_comments_can_be_switched_off_deleted_and_reported(): void
    {
        Notification::fake();
        $owner = MemberProfile::factory()->create(['username' => 'fixture_owner', 'visibility' => 'members']);
        $visitor = MemberProfile::factory()->create(['username' => 'fixture_visitor'])->user;

        $this->actingAs($visitor)->post(route('community.members.comment', 'fixture_owner'), ['body' => 'Fixture kind words.'])->assertRedirect();
        $this->actingAs($visitor)->get(route('community.members.show', 'fixture_owner'))->assertSee('Fixture kind words.');
        Notification::assertSentTo($owner->user, MemberNotification::class, fn ($n) => $n->type === 'profile_comment');

        $comment = $owner->comments()->sole();
        $reporter = MemberProfile::factory()->create(['username' => 'fixture_reporter'])->user;
        $this->actingAs($reporter)->post(route('community.comments.report', $comment), ['reason' => 'abuse'])->assertRedirect();
        $this->assertDatabaseHas('forum_reports', ['comment_id' => $comment->id, 'reason' => 'abuse']);

        // The profile's owner removes comments on their profile.
        $this->actingAs($owner->user)->delete(route('community.comments.destroy', $comment))->assertRedirect();
        $this->assertSoftDeleted($comment);

        $owner->update(['comments_enabled' => false]);
        $this->actingAs($visitor)->post(route('community.members.comment', 'fixture_owner'), ['body' => 'Another.'])->assertForbidden();
    }

    public function test_details_follow_the_chosen_visibility(): void
    {
        $profile = MemberProfile::factory()->create(['username' => 'fixture_hidden', 'bio' => 'Fixture hidden bio.', 'visibility' => 'members']);

        $this->get(route('community.members.show', 'fixture_hidden'))->assertOk()->assertDontSee('Fixture hidden bio.');
        $this->actingAs(User::factory()->create())->get(route('community.members.show', 'fixture_hidden'))->assertSee('Fixture hidden bio.');

        $profile->update(['visibility' => 'private']);
        $this->actingAs(User::factory()->create())->get(route('community.members.show', 'fixture_hidden'))->assertDontSee('Fixture hidden bio.');
        $this->actingAs($profile->user)->get(route('community.members.show', 'fixture_hidden'))->assertSee('Fixture hidden bio.');
    }

    public function test_usernames_are_unique_and_well_formed(): void
    {
        MemberProfile::factory()->create(['username' => 'taken_name']);
        $member = User::factory()->create();

        $this->actingAs($member)->patch(route('member-profile.update'), ['username' => 'taken_name', 'visibility' => 'members'])->assertSessionHasErrorsIn('memberProfile', 'username');
        $this->actingAs($member)->patch(route('member-profile.update'), ['username' => 'Bad Name!', 'visibility' => 'members'])->assertSessionHasErrorsIn('memberProfile', 'username');
    }
}
