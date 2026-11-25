<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_uses_fictional_addresses_and_is_seeded_once(): void
    {
        $this->seed(DemoSeeder::class);
        $users = User::query()->count();
        $this->seed(DemoSeeder::class);

        $this->assertSame($users, User::query()->count());
        User::query()->each(fn (User $user) => $this->assertStringEndsWith('@demo.example.test', $user->email));
        $this->assertGreaterThan(0, Task::query()->count());
    }

    public function test_it_refuses_production(): void
    {
        $this->app['env'] = 'production';
        $this->expectException(RuntimeException::class);

        $this->app->make(DemoSeeder::class)->run();
    }

    public function test_the_demo_data_can_be_removed_without_touching_other_data(): void
    {
        $this->seed(DemoSeeder::class);
        $member = User::factory()->create();
        $task = Task::factory()->for($member)->create();

        $this->artisan('saas:remove-sample-data', ['--force' => true])->assertSuccessful();

        $this->assertSame([$member->id], User::query()->pluck('id')->all());
        $this->assertSame([$task->id], Task::query()->pluck('id')->all());
        $this->assertSame(0, Post::query()->count());
    }
}
