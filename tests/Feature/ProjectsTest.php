<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Property;
use App\Support\SharePicture;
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

    public function test_staff_draw_the_plan_on_the_grid_and_visitors_get_a_generated_plan_pdf(): void
    {
        Storage::fake(Project::DISK);
        $staff = $this->staff('property_manager');
        // Two streets across, one down between the plots and the amenities, a pool and a gate.
        $grid = ['cells' => [
            ['s15', 's15', 's15', 's15', 's15'],
            ['p', 'p', 's12', 'pool', 'gate'],
            ['p', 'p', 's12', 'pool', 'pool'],
            ['r36', 'r36', 'r36', 'r36', 'r36'],
        ]];
        $fields = ['title' => ['en' => 'Fixture Oasis Compound'], 'kind' => 'residential', 'status' => 'published'];

        // A street width outside the list, or rows of different lengths, are refused.
        $bad = $grid;
        $bad['cells'][0][0] = 's13';
        $this->actingAsStaff($staff)->post(route('admin.projects.store'), [...$fields, 'layout' => json_encode($bad)])->assertSessionHasErrors('layout');
        $this->post(route('admin.projects.store'), [...$fields, 'layout' => json_encode(['cells' => [['p', 'p'], ['p']]])])->assertSessionHasErrors('layout');

        $this->post(route('admin.projects.store'), [...$fields, 'layout' => json_encode($grid)])->assertRedirect();
        $project = Project::query()->sole();
        $this->assertSame($grid['cells'], $project->planGrid()['cells']);
        $this->assertSame(4, $project->planCapacity());

        // The drawing: the full-width rows become one street each, the side street one tile down,
        // and the pool (not a rectangle) a tile a cell, labelled once.
        $tiles = collect($project->planDrawing()['tiles']);
        $this->assertSame(['15 m street', '36 m road (commercial)', '12 m street'], $tiles->where('kind', 'street')->pluck('label')->all());
        $this->assertSame([false, false, true], $tiles->where('kind', 'street')->pluck('vertical')->all());
        $this->assertSame(['Pool', '', ''], $tiles->where('amenity', 'pool')->pluck('label')->values()->all());
        $this->assertSame(1, $tiles->where('amenity', 'gate')->count());

        $this->post(route('admin.projects.plots.store', $project), ['from' => 1, 'count' => 4, 'area' => 300]);
        $plot = $project->plots()->where('number', '1')->sole();
        $this->put(route('admin.projects.plots.update', $project), ['plots' => [$plot->id => ['number' => '1', 'area' => 300, 'price' => 1850000, 'status' => 'available']]]);
        auth()->logout();

        // The page draws the template: streets, the amenities and the plots, with prices in Western digits.
        $this->withSession(['locale' => 'ar'])->get($project->url())->assertOk()
            ->assertSee('data-test="plan-drawing"', false)->assertSee(__('projects.plan.amenities.pool', [], 'ar'))
            ->assertSee('1,850,000');

        // With no uploaded file, the plan PDF is made from the project.
        $this->assertStringEndsWith('/'.$project->slug.'.pdf', $project->brochureUrl());
        $this->get($project->brochureUrl())->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(str_replace($project->slug.'.pdf', 'other.pdf', $project->brochureUrl()))->assertNotFound();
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

    public function test_shared_property_and_project_links_show_their_own_first_photo(): void
    {
        Storage::fake('media');
        $png = UploadedFile::fake()->image('photo.png', 1000, 1000)->getContent();
        Storage::disk('media')->put('fixture/villa.png', $png);
        $property = Property::factory()->create(['title' => ['en' => 'Fixture shared villa']]);
        $property->images()->create(['path' => 'fixture/villa.png', 'sort_order' => 1]);
        $project = Project::query()->create(['slug' => 'fixture-shared-plan', 'kind' => 'land', 'title' => ['en' => 'Fixture shared plan'], 'status' => 'published', 'published_at' => now()]);
        $project->images()->create(['path' => 'fixture/villa.png', 'sort_order' => 1]);

        foreach ([[$property->url(), route('share.property', $property)], [$project->url(), route('share.project', $project)]] as [$page, $picture]) {
            $address = $picture.'?v='.SharePicture::version('fixture/villa.png');
            $this->get($page)->assertOk()->assertSee('<meta property="og:image" content="'.e($address).'">', false)->assertSee('<meta property="og:image:width" content="1200">', false);
            $jpeg = $this->get($address)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->getContent();
            $this->assertSame([SharePicture::WIDTH, SharePicture::HEIGHT], array_slice(getimagesizefromstring($jpeg), 0, 2));
        }

        // Not for pages visitors cannot open.
        $project->update(['status' => 'draft']);
        $this->get(route('share.project', $project))->assertNotFound();
    }
}
