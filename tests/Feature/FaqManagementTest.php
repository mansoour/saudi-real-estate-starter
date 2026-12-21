<?php

namespace Tests\Feature;

use App\Models\Faq;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class FaqManagementTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_the_starting_questions_show_on_the_help_and_home_pages(): void
    {
        $this->assertSame(4, Faq::query()->where('on_home', true)->count());

        $this->get(route('help'))->assertOk()->assertSee('How do I book a viewing?');
        // The home page's questions start switched off; staff switch them on.
        $this->actingAsStaff($this->staff())->put(route('admin.homepage.sections.update', 'faq'), ['enabled' => '1'])->assertSessionHasNoErrors();
        $home = $this->get('/')->assertSee('data-test="faq"', false)->assertSee('Are the listings checked?')->assertDontSee('How do I book a viewing?')
            ->assertSee(route('help'), false)->assertSee(__('public.home.faq_more'))->assertSee(__('public.home.faq_help'));
        $this->assertSame(0, preg_match_all('/<details[^>]*data-test="faq"[^>]*\sopen\s*>/', $home->getContent()));
    }

    public function test_staff_add_edit_and_delete_questions_in_every_language(): void
    {
        $owner = $this->staff();

        $this->actingAsStaff($owner)->get(route('admin.faqs.index'))->assertOk()->assertSee('data-test="faq-row"', false);
        $this->actingAsStaff($owner)->post(route('admin.faqs.store'), [
            'question' => ['en' => 'Fixture question?', 'ar' => 'سؤال تجريبي؟'],
            'answer' => ['en' => 'Fixture answer.'],
            'sort_order' => 0, 'is_published' => 1, 'on_home' => 1,
        ])->assertRedirect(route('admin.faqs.index'));

        $faq = Faq::query()->latest('id')->first();
        $this->put(route('admin.homepage.sections.update', 'faq'), ['enabled' => '1'])->assertSessionHasNoErrors();
        $this->get('/')->assertSee('Fixture question?');
        $this->withSession(['locale' => 'ar'])->get(route('help'))->assertSee('سؤال تجريبي؟');

        $this->actingAsStaff($owner)->put(route('admin.faqs.update', $faq), [
            'question' => ['en' => 'Fixture question?'], 'answer' => ['en' => 'Fixture answer.'],
            'sort_order' => 0, 'is_published' => 0, 'on_home' => 1,
        ])->assertRedirect();
        auth()->logout();
        $this->get('/')->assertDontSee('Fixture question?');
        $this->get(route('help'))->assertDontSee('Fixture question?');

        $this->actingAsStaff($owner)->delete(route('admin.faqs.destroy', $faq))->assertRedirect();
        $this->assertModelMissing($faq);
    }

    public function test_questions_need_english_text_and_members_cannot_manage_them(): void
    {
        $this->actingAsStaff($this->staff())->post(route('admin.faqs.store'), ['question' => ['ar' => 'سؤال'], 'answer' => [], 'sort_order' => 0])
            ->assertSessionHasErrors(['question.en', 'answer.en']);

        $this->actingAs(User::factory()->create())->get(route('admin.faqs.index'))->assertForbidden();
    }
}
