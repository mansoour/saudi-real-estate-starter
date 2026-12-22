<?php

namespace Tests\Feature\Admin;

use App\Branding\Branding;
use App\Branding\Styling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class StylingTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_defaults_use_the_shipped_heading_and_text_fonts_and_the_saas_palette_on_every_surface(): void
    {
        foreach (['/', '/login', '/app', '/about'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('--primary: 9 79 51;', false)
                ->assertSee('--accent: 205 170 113;', false)
                ->assertSee('--font-heading: Saudi Riyal, Site Playfair Display', false)
                ->assertSee('--font-body: Saudi Riyal, Site Inter', false)
                ->assertSee('fonts/fonts.css', false)
                ->assertDontSee('fonts.googleapis.com')->assertDontSee('fonts.bunny.net');
        }
        $this->actingAsStaff($this->staff())->get(route('admin.branding.edit'))->assertOk()
            ->assertSee(__('admin.styling.title'))->assertSee('data-test="styling-preview"', false);
        $this->get('/account')->assertOk()->assertSee('--primary: 9 79 51;', false);
    }

    public function test_saving_changes_updates_cached_tokens_fonts_and_the_audit_log(): void
    {
        $styling = app(Styling::class);
        $values = $styling->all();
        $values['light']['primary'] = '#123456';
        $values['dark']['primary'] = '#abcdef';
        $values['light']['surface'] = '#fafafa';
        $values['fonts'] = ['body' => 'Roboto', 'heading' => 'Roboto', 'arabic' => 'Cairo'];
        $owner = $this->staff();

        $this->actingAsStaff($owner)->put(route('admin.branding.styling.update'), $values)
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.branding.edit').'#styling');

        $this->assertSame($values, $styling->all());
        $this->assertSame($values, json_decode(DB::table('settings')->where('key', 'styling')->value('value'), true));
        $this->assertDatabaseHas('audit_logs', ['action' => 'styling.updated', 'actor_id' => $owner->id]);
        $this->get('/app')->assertOk()->assertSee('--primary: 18 52 86;', false)
            ->assertSee('--primary: 171 205 239;', false)->assertSee('--surface: 250 250 250;', false)
            ->assertSee('--on-primary: 0 0 0;', false)
            ->assertSee('family=Roboto:wght@400;500;600;700&amp;family=Cairo:wght@400;500;600;700', false);
    }

    public function test_reset_restores_colours_and_default_fonts_without_changing_branding(): void
    {
        $owner = $this->staff();
        $values = app(Styling::class)->defaults();
        $values['fonts']['heading'] = 'Roboto';
        $values['light']['primary'] = '#000000';
        $this->actingAsStaff($owner)->put(route('admin.branding.styling.update'), $values);
        app(Branding::class)->save(['name' => ['en' => 'Test identity']], $owner);

        $this->post(route('admin.branding.styling.reset'))->assertRedirect(route('admin.branding.edit').'#styling');

        $this->assertSame(app(Styling::class)->defaults(), app(Styling::class)->all());
        $this->get('/')->assertSee('Test identity')->assertSee('--primary: 9 79 51;', false)
            ->assertSee('--font-heading: Saudi Riyal, Site Playfair Display', false)->assertDontSee('Roboto');
    }

    public function test_guests_and_members_without_branding_permission_cannot_read_save_or_reset(): void
    {
        $this->get(route('admin.branding.edit'))->assertRedirect(route('login'));
        $this->put(route('admin.branding.styling.update'), [])->assertRedirect(route('login'));
        $this->post(route('admin.branding.styling.reset'))->assertRedirect(route('login'));
        $this->actingAsStaff($this->staff('support'));
        $this->get(route('admin.branding.edit'))->assertForbidden();
        $this->put(route('admin.branding.styling.update'), app(Styling::class)->defaults())->assertForbidden();
        $this->post(route('admin.branding.styling.reset'))->assertForbidden();
        $this->assertDatabaseMissing('settings', ['key' => 'styling']);
    }

    /** @return array<string, array{string, mixed}> */
    public static function invalidValues(): array
    {
        return [
            'CSS injection' => ['light.primary', '#ffffff; color:red'],
            'missing colour' => ['dark.text', ''],
            'unknown font' => ['fonts.body', 'Unlisted Font'],
            'font injection' => ['fonts.heading', '</style><script>alert(1)</script>'],
            'wrong script font' => ['fonts.arabic', 'Inter'],
            'unknown token' => ['light.unexpected', '#ffffff'],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_settings_are_rejected_without_changing_saved_styles(string $field, mixed $value): void
    {
        $values = app(Styling::class)->defaults();
        data_set($values, $field, $value);

        $this->actingAsStaff($this->staff())->put(route('admin.branding.styling.update'), $values)
            ->assertSessionHasErrors($field === 'light.unexpected' ? 'light' : $field);

        $this->assertDatabaseMissing('settings', ['key' => 'styling']);
    }

    public function test_empty_submission_requires_both_palettes_and_all_font_choices(): void
    {
        $this->actingAsStaff($this->staff())->put(route('admin.branding.styling.update'), [])
            ->assertSessionHasErrors(['light.primary', 'dark.primary', 'fonts.body', 'fonts.heading', 'fonts.arabic']);
    }
}
