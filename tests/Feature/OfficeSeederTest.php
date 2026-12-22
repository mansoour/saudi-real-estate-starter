<?php

namespace Tests\Feature;

use App\Models\PaymentAccount;
use App\Models\Testimonial;
use Database\Seeders\OfficeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OfficeSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_adds_the_office_accounts_and_reviews_once_and_the_reviews_show_as_they_are(): void
    {
        $this->seed(OfficeSeeder::class);
        $this->seed(OfficeSeeder::class);

        $this->assertSame(8, PaymentAccount::query()->count());
        $this->assertSame(4, Testimonial::query()->onHome()->count());
        $this->withSession(['locale' => 'ar'])->get('/')->assertSee('data-test="testimonials"', false)
            ->assertSee('عبدالله العتيبي')->assertSee('الرياض | شراء فيلا')
            ->assertDontSee('data-test="testimonial-sample-notice"', false)->assertDontSee(__('public.home.testimonials_sample_label', [], 'ar'));
    }
}
