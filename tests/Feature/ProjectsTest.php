<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class ProjectsTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    public function test_staff_create_a_land_plan_add_its_plots_and_visitors_see_what_is_available(): void
    {
        Storage::fake(Project::DISK);
        $staff = $this->staff('property_manager');
        $this->actingAsStaff($this->staff('content_editor'))->get(route('admin.projects.index'))->assertForbidden();

        $this->actingAsStaff($staff)->post(route('admin.projects.store'), [
            'title' => ['en' => 'Fixture Horizon Plan', 'ar' => 'مخطط تجريبي'],
            'features' => ['en' => "Paved streets\nA park"],
            'kind' => 'land', 'status' => 'published', 'city' => 'riyadh', 'district' => 'al_qirawan',
            'latitude' => '24.856', 'longitude' => '46.576',
            'brochure' => UploadedFile::fake()->create('plan.pdf', 300, 'application/pdf'),
        ])->assertRedirect();
        $project = Project::query()->sole();
        $this->assertSame('fixture-horizon-plan', $project->slug);
        Storage::disk(Project::DISK)->assertExists($project->brochure_path);

        // Ten plots in bulk, then three of them reserved or sold and one priced.
        $this->post(route('admin.projects.plots.store', $project), ['from' => 1, 'count' => 10, 'area' => 625])->assertRedirect();
        $plots = $project->plots()->get();
        $this->assertCount(10, $plots);
        $rows = $plots->mapWithKeys(fn ($plot) => [$plot->id => ['number' => $plot->number, 'area' => $plot->number === '1' ? 700 : 625, 'price' => $plot->number === '1' ? 850000 : null,
            'status' => match ($plot->number) {
                '2' => 'reserved', '3', '4' => 'sold', default => 'available'
            }]])->all();
        $this->put(route('admin.projects.plots.update', $project), ['plots' => $rows])->assertRedirect();
        $this->assertSame(['available' => 7, 'reserved' => 1, 'sold' => 2], $project->fresh()->counts());
        auth()->logout();

        // The list and the page: counts, the smallest available area, the plan, the plots and the brochure.
        $this->get(route('projects.index'))->assertOk()->assertSee('Fixture Horizon Plan')->assertSee('data-test="project-card"', false);
        $this->get($project->url())->assertOk()
            ->assertSee('data-test="project-plan"', false)->assertSee('data-plot="10"', false)
            ->assertSee(__('projects.area', ['area' => '625']))->assertSee('Paved streets')
            ->assertSee($project->fresh()->brochureUrl(), false);
        $this->get($project->fresh()->brochureUrl())->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_a_draft_is_hidden_from_visitors_and_plots_can_be_drawn_on_the_plan_picture(): void
    {
        Storage::fake(Project::DISK);
        $staff = $this->staff('property_manager');
        $this->actingAsStaff($staff)->post(route('admin.projects.store'), [
            'title' => ['en' => 'Fixture Draft Plan'], 'kind' => 'residential', 'status' => 'draft',
            'plan' => UploadedFile::fake()->image('plan.png', 1200, 800),
        ])->assertRedirect();
        $project = Project::query()->sole();
        $this->post(route('admin.projects.plots.store', $project), ['from' => 1, 'count' => 2]);
        [$first, $second] = $project->plots()->get()->all();

        $this->putJson(route('admin.projects.plots.shape', [$project, $first]), ['points' => [[10, 10], [30, 10], [30, 30]]])->assertOk();
        $this->putJson(route('admin.projects.plots.shape', [$project, $second]), ['points' => [[40, 10], [60, 10]]])->assertStatus(422);
        $this->assertFalse($project->fresh()->plotsAreDrawn(), 'one plot still has no shape');
        $this->putJson(route('admin.projects.plots.shape', [$project, $second]), ['points' => [[40, 10], [60, 10], [60, 30], [40, 30]]])->assertOk();
        $this->assertTrue($project->fresh()->plotsAreDrawn());

        // Staff can preview the draft; visitors cannot open it.
        $this->get($project->url())->assertOk()->assertSee('<polygon', false);
        auth()->logout();
        $this->get($project->url())->assertNotFound();
        $this->get(route('projects.index'))->assertDontSee('Fixture Draft Plan');
    }
}
