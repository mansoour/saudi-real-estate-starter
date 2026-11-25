<?php

namespace Tests\Feature;

use App\Models\Testimonial;
use App\Models\User;
use App\Notifications\MemberNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class ReviewsTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private function review(array $overrides = []): array
    {
        return ['rating' => 5, 'quote' => 'Fixture review: Starter kept every deadline in one place.', 'show_name' => '1', 'consent' => '1', ...$overrides];
    }

    public function test_a_member_review_waits_for_approval_then_shows_and_the_member_is_told(): void
    {
        Notification::fake();
        $staff = $this->staff('owner');
        $member = User::factory()->create(['name' => 'Fixture Student']);

        $this->actingAs($member)->post(route('reviews.store'), $this->review())->assertRedirect(route('reviews.index'))->assertSessionHas('review', 'submitted');
        $review = Testimonial::query()->sole();
        $this->assertSame(['pending', false, $member->id], [$review->status, $review->is_published, $review->user_id]);
        $this->assertNotNull($review->plan_code);
        Notification::assertSentTo($staff, MemberNotification::class, fn ($n) => $n->type === 'staff_new_review');

        // Waiting: not among the published reviews (the member still sees it in their own form).
        $this->get(route('reviews.index'))->assertOk()->assertDontSee('data-test="review-card"', false)->assertSee('data-test="my-review-status"', false);

        $this->actingAsStaff($staff)->post(route('admin.testimonials.approve', $review))->assertRedirect();
        Notification::assertSentTo($member, MemberNotification::class, fn ($n) => $n->type === 'review_approved');

        $this->app['auth']->forgetGuards();
        $this->get(route('reviews.index'))->assertSee('data-test="review-card"', false)->assertSee('Fixture review: Starter kept')->assertSee('Fixture Student');
        // Approved is not the home page: staff pick it for that.
        $this->get('/')->assertDontSee('Fixture review: Starter kept');
        $this->actingAsStaff($staff)->post(route('admin.testimonials.visibility', $review), ['on_home' => '1'])->assertRedirect();
        $this->assertTrue($review->fresh()->on_home);
    }

    public function test_a_staff_members_own_review_alerts_the_rest_of_the_team_not_them(): void
    {
        Notification::fake();
        $owner = $this->staff('owner');
        $colleague = $this->staff('owner');

        $this->actingAs($owner)->post(route('reviews.store'), $this->review())->assertSessionHas('review', 'submitted');

        Notification::assertSentTo($colleague, MemberNotification::class, fn ($n) => $n->type === 'staff_new_review');
        Notification::assertNotSentTo($owner, MemberNotification::class, fn ($n) => $n->type === 'staff_new_review');
    }

    public function test_anonymous_reviews_hide_the_name_and_changes_go_back_for_approval(): void
    {
        $member = User::factory()->create(['name' => 'Fixture Hidden Name']);
        Testimonial::query()->create(['user_id' => $member->id, 'author_name' => $member->name, 'show_name' => false, 'quote' => ['en' => 'Fixture anonymous review text here.'],
            'rating' => 4, 'consent_confirmed' => true, 'status' => 'approved', 'is_published' => true]);

        $this->get(route('reviews.index'))->assertSee('Fixture anonymous review text here.')->assertDontSee('Fixture Hidden Name')->assertSee(__('public.reviews.anonymous'));

        $this->actingAs($member)->post(route('reviews.store'), $this->review(['quote' => 'Fixture changed review, waiting again.']))->assertSessionHas('review', 'updated');
        $this->assertSame('pending', Testimonial::query()->sole()->status);
        $this->assertSame(1, Testimonial::query()->count());
    }

    public function test_a_review_needs_stars_words_and_consent_and_only_staff_moderate(): void
    {
        $member = User::factory()->create();

        $this->actingAs($member)->post(route('reviews.store'), $this->review(['consent' => '0', 'rating' => 9, 'quote' => 'short']))
            ->assertSessionHasErrors(['consent', 'rating', 'quote']);
        $this->post(route('reviews.store'), $this->review());
        $review = Testimonial::query()->sole();

        $this->actingAs($member)->post(route('admin.testimonials.approve', $review))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->post(route('reviews.store'), $this->review())->assertRedirect(route('login'));
    }

    public function test_staff_choose_which_language_home_page_shows_a_review_and_the_reviews_page_shows_all(): void
    {
        $staff = $this->staff('owner');
        $base = ['author_title' => ['en' => 'Fixture student'], 'rating' => 5, 'sort_order' => 0, 'consent_confirmed' => '1', 'is_published' => '1', 'on_home' => '1'];
        $this->actingAsStaff($staff)->post(route('admin.testimonials.store'), $base + ['author_name' => 'Fixture Arabic Only', 'quote' => ['ar' => 'نص تجريبي للتقييم العربي هنا.', 'en' => 'Fixture Arabic only review.'], 'locale' => 'ar'])->assertRedirect();
        $this->actingAsStaff($staff)->post(route('admin.testimonials.store'), $base + ['author_name' => 'Fixture Both Languages', 'quote' => ['ar' => 'نص تجريبي للتقييم في اللغتين.', 'en' => 'Fixture review in both languages.'], 'locale' => ''])->assertRedirect();

        $this->assertSame(['ar', null], Testimonial::query()->orderBy('id')->pluck('locale')->all());
        $this->withSession(['locale' => 'en'])->get('/')->assertSee('Fixture Both Languages')->assertDontSee('Fixture Arabic Only');
        $this->withSession(['locale' => 'ar'])->get('/')->assertSee('Fixture Both Languages')->assertSee('Fixture Arabic Only');
        $this->withSession(['locale' => 'en'])->get(route('reviews.index'))->assertSee('Fixture Arabic Only')->assertSee('Fixture Both Languages');
    }
}
