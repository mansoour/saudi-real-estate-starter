<?php

namespace Tests\Feature;

use App\Jobs\TransferMediaJob;
use App\Models\User;
use App\Operations\BackupRestoreCheck;
use App\Operations\HealthReport;
use App\Settings\SecretStore;
use App\Settings\SettingsService;
use App\Support\CloudStorage;
use App\Support\MediaTransfer;
use App\Support\SplitStorageAdapter;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Config;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Tests\Concerns\ActsAsStaff;
use Tests\TestCase;

class CloudStorageTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private string $scratch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scratch = storage_path('framework/testing/cloud-storage-'.getmypid());
        File::ensureDirectoryExists("{$this->scratch}/server");
        File::ensureDirectoryExists("{$this->scratch}/r2");
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->scratch);
        parent::tearDown();
    }

    /** @param array<string, mixed> $values */
    private function settings(array $values): void
    {
        app(SettingsService::class)->update($values, User::factory()->create());
    }

    private function setUpR2(): void
    {
        $owner = User::factory()->create();
        $this->settings(['storage.r2_account_id' => str_repeat('a', 32), 'storage.r2_bucket' => 'fixture-bucket']);
        app(SecretStore::class)->put('r2_access_key_id', 'FIXTUREKEY123', $owner);
        app(SecretStore::class)->put('r2_secret_access_key', 'FIXTURESECRET456', $owner);
    }

    /** Two local folders stand in for this server and the bucket. */
    private function split(array $r2Folders): SplitStorageAdapter
    {
        return new SplitStorageAdapter(
            new LocalFilesystemAdapter("{$this->scratch}/server"),
            new LocalFilesystemAdapter("{$this->scratch}/r2"),
            $r2Folders,
            'media',
            ['variants'],
        );
    }

    public function test_new_files_go_where_their_folder_is_kept_and_old_ones_are_read_from_the_other_place(): void
    {
        File::put("{$this->scratch}/server/blog-old.txt", 'x');
        File::ensureDirectoryExists("{$this->scratch}/server/blog");
        File::put("{$this->scratch}/server/blog/old.jpg", 'old cover');
        File::ensureDirectoryExists("{$this->scratch}/r2/institutions");
        File::put("{$this->scratch}/r2/institutions/logo.png", 'logo on r2');
        $disk = $this->split(['blog']);

        // Blog is on R2: a new cover goes there; one not copied yet is read from the server.
        $disk->write('blog/new.jpg', 'new cover', new Config);
        $this->assertFileExists("{$this->scratch}/r2/blog/new.jpg");
        $this->assertFileDoesNotExist("{$this->scratch}/server/blog/new.jpg");
        $this->assertSame('old cover', $disk->read('blog/old.jpg'));
        $this->assertSame(9, $disk->fileSize('blog/old.jpg')->fileSize());

        // A folder kept on the server stays there, but a file left on R2 is still found.
        $disk->write('institutions/new.png', 'new logo', new Config);
        $this->assertFileExists("{$this->scratch}/server/institutions/new.png");
        $this->assertSame('logo on r2', $disk->read('institutions/logo.png'));

        // Lighter copies always stay on the server.
        $disk->write('variants/abc.webp', 'webp', new Config);
        $this->assertFileExists("{$this->scratch}/server/variants/abc.webp");

        // As the picture routes use it: a Laravel disk streaming the file.
        $laravel = new FilesystemAdapter(new Filesystem($disk), $disk);
        $response = $laravel->response('blog/new.jpg', null, ['Content-Type' => 'image/jpeg']);
        $this->assertSame('9', (string) $response->headers->get('Content-Length'));
        ob_start();
        $response->sendContent();
        $this->assertSame('new cover', ob_get_clean());

        // Deleting removes a file from both places.
        File::ensureDirectoryExists("{$this->scratch}/r2/blog");
        File::put("{$this->scratch}/r2/blog/old.jpg", 'old cover');
        $disk->delete('blog/old.jpg');
        $this->assertFalse($disk->fileExists('blog/old.jpg'));
        $this->assertFileDoesNotExist("{$this->scratch}/server/blog/old.jpg");
        $this->assertFileDoesNotExist("{$this->scratch}/r2/blog/old.jpg");
    }

    public function test_what_is_known_about_a_file_on_r2_is_remembered_until_it_changes_here(): void
    {
        File::ensureDirectoryExists("{$this->scratch}/r2/blog");
        File::put("{$this->scratch}/r2/blog/cover.jpg", 'cover');
        $disk = $this->split(['blog']);

        $this->assertTrue($disk->fileExists('blog/cover.jpg'));
        $this->assertSame(5, $disk->fileSize('blog/cover.jpg')->fileSize());

        // R2 is not asked again: the answers come from memory.
        File::put("{$this->scratch}/r2/blog/cover.jpg", 'a longer cover');
        $this->assertSame(5, $disk->fileSize('blog/cover.jpg')->fileSize());

        // Written through the disk, it is looked up afresh.
        $disk->write('blog/cover.jpg', 'replaced', new Config);
        $this->assertSame(8, $disk->fileSize('blog/cover.jpg')->fileSize());
    }

    public function test_r2_is_used_only_once_set_up_and_backups_get_their_copy_when_chosen(): void
    {
        $cloud = app(CloudStorage::class);
        $this->settings(['storage.r2_places' => ['blog', 'backups']]);
        $cloud->configure();
        $this->assertSame('local', config('filesystems.disks.media.driver'));
        $this->assertSame(['backups'], config('backup.backup.destination.disks'));
        $this->assertSame([], $cloud->onR2());

        $this->setUpR2();
        $cloud->configure();

        $this->assertSame('split', config('filesystems.disks.media.driver'));
        $this->assertSame(['blog'], config('filesystems.disks.media.r2_folders'));

        // Both disks open, and files kept on this server are read from it (no request to R2).
        File::ensureDirectoryExists("{$this->scratch}/app/public/institutions");
        File::put("{$this->scratch}/app/public/institutions/logo.png", 'fixture logo');
        $this->app->useStoragePath($this->scratch);
        Storage::forgetDisk(['media', 'uploads']);
        $this->assertInstanceOf(SplitStorageAdapter::class, Storage::disk('media')->getAdapter());
        $this->assertInstanceOf(SplitStorageAdapter::class, Storage::disk('uploads')->getAdapter());
        $this->assertSame('fixture logo', Storage::disk('media')->get('institutions/logo.png'));
        $this->assertSame([], config('filesystems.disks.uploads.r2_folders'));
        $this->assertSame('backups', config('filesystems.disks.r2-backups.root'));
        $this->assertSame(['backups', 'r2-backups'], config('backup.backup.destination.disks'));
        $this->assertSame(['backups', 'r2-backups'], config('backup.monitor_backups.0.disks'));
    }

    public function test_chat_pictures_follow_their_own_choice_and_not_the_member_uploads(): void
    {
        $this->setUpR2();
        $where = function (array $places): array {
            $this->settings(['storage.r2_places' => $places]);
            app(CloudStorage::class)->configure();
            $disk = Storage::disk('uploads')->getAdapter();

            return [$disk->keptOnR2('chat-images/2026-11/a.jpg'), $disk->keptOnR2('avatars/a.jpg')];
        };

        $this->assertSame([true, false], $where(['chat_images']));
        $this->assertSame([false, true], $where(['uploads']));
        $this->assertSame([true, true], $where(['uploads', 'chat_images']));
    }

    public function test_a_copy_of_chat_pictures_takes_only_them_and_a_copy_of_uploads_leaves_them(): void
    {
        $this->app->useStoragePath($this->scratch);
        File::ensureDirectoryExists("{$this->scratch}/app/private/uploads/chat-images/2026-11");
        File::ensureDirectoryExists("{$this->scratch}/app/private/uploads/avatars");
        File::put("{$this->scratch}/app/private/uploads/chat-images/2026-11/a.jpg", 'fixture picture');
        File::put("{$this->scratch}/app/private/uploads/avatars/a.jpg", 'fixture avatar');
        $bucket = "{$this->scratch}/bucket";
        $this->mock(CloudStorage::class, fn ($mock) => $mock->shouldReceive('disk')->andReturn(['driver' => 'local', 'root' => $bucket]));

        $this->assertSame(1, app(MediaTransfer::class)->run('chat_images')['copied']);
        $this->assertFileExists("{$bucket}/chat-images/2026-11/a.jpg");
        $this->assertFileDoesNotExist("{$bucket}/avatars/a.jpg");

        File::delete("{$bucket}/chat-images/2026-11/a.jpg");
        $this->assertSame(1, app(MediaTransfer::class)->run('uploads')['copied']);
        $this->assertFileExists("{$bucket}/avatars/a.jpg");
        $this->assertFileDoesNotExist("{$bucket}/chat-images/2026-11/a.jpg");
    }

    public function test_choosing_where_files_are_kept_starts_the_copies_needed(): void
    {
        Queue::fake();
        $staff = $this->actingAsStaff($this->staff());
        $form = fn (array $r2) => ['places' => array_fill_keys($r2, 'r2') + array_fill_keys(CloudStorage::PLACES, 'server')];

        // Not set up: R2 cannot be chosen; this server always can.
        $staff->put(route('admin.integrations.storage-places'), $form(['blog']))->assertSessionHas('status', 'storage-places-not-ready');
        $staff->put(route('admin.integrations.storage-places'), $form([]))->assertSessionHas('status', 'storage-places-saved');
        Queue::assertNothingPushed();

        $this->setUpR2();
        $staff->put(route('admin.integrations.storage-places'), ['places' => ['blog' => 'moon']])->assertSessionHasErrors('places.blog');
        $staff->put(route('admin.integrations.storage-places'), $form(['blog', 'backups']))->assertSessionHas('status', 'storage-places-saved');
        $this->assertSame(['blog', 'backups'], app(SettingsService::class)->get('storage.r2_places'));
        Queue::assertPushed(TransferMediaJob::class, 1);
        Queue::assertPushed(TransferMediaJob::class, fn (TransferMediaJob $job) => $job->place === 'blog' && $job->direction === MediaTransfer::TO_R2);

        // Back to the server: the blog's pictures are copied back.
        $staff->put(route('admin.integrations.storage-places'), $form(['backups']));
        Queue::assertPushed(TransferMediaJob::class, fn (TransferMediaJob $job) => $job->place === 'blog' && $job->direction === MediaTransfer::TO_SERVER);
        $staff->get(route('admin.integrations.index'))->assertOk()->assertSee('data-test="place-blog-copy"', false)->assertSee(__('admin.integrations.storage.places.copy.queued'));
    }

    public function test_a_copy_takes_only_that_kind_of_file_skips_ones_already_there_and_deletes_nothing(): void
    {
        $bucket = "{$this->scratch}/r2";
        File::ensureDirectoryExists("{$this->scratch}/app/public/blog");
        File::put("{$this->scratch}/app/public/blog/cover.jpg", 'fixture cover');
        File::put("{$this->scratch}/app/public/blog/.gitignore", '*');
        File::ensureDirectoryExists("{$this->scratch}/app/public/institutions");
        File::put("{$this->scratch}/app/public/institutions/logo.png", 'fixture logo');
        $this->app->useStoragePath($this->scratch);
        $this->mock(CloudStorage::class, fn ($mock) => $mock->shouldReceive('disk')->andReturn(['driver' => 'local', 'root' => $bucket]));

        $first = app(MediaTransfer::class)->run('blog');
        $again = app(MediaTransfer::class)->run('blog');

        $this->assertSame([1, 0, 0], [$first['copied'], $first['skipped'], $first['failed']]);
        $this->assertSame([0, 1], [$again['copied'], $again['skipped']]);
        $this->assertSame('fixture cover', File::get("{$bucket}/blog/cover.jpg"));
        $this->assertFileDoesNotExist("{$bucket}/blog/.gitignore");
        $this->assertFileDoesNotExist("{$bucket}/institutions/logo.png");
        $this->assertFileExists("{$this->scratch}/app/public/blog/cover.jpg");
        $this->assertSame('done', Cache::get(MediaTransfer::statusKey('blog'))['state']);
    }

    public function test_uploads_at_the_top_of_the_bucket_are_copied_back_without_the_pictures_or_backups(): void
    {
        $bucket = "{$this->scratch}/r2";
        foreach (['avatars/fixture.jpg', 'media/blog/cover.jpg', 'backups/saas/fixture.zip'] as $path) {
            File::ensureDirectoryExists(dirname("{$bucket}/{$path}"));
            File::put("{$bucket}/{$path}", 'fixture');
        }
        $this->app->useStoragePath($this->scratch);
        $this->mock(CloudStorage::class, fn ($mock) => $mock->shouldReceive('disk')->andReturn(['driver' => 'local', 'root' => $bucket]));

        $status = app(MediaTransfer::class)->run('uploads', MediaTransfer::TO_SERVER);

        $this->assertSame(1, $status['copied']);
        $this->assertFileExists("{$this->scratch}/app/private/uploads/avatars/fixture.jpg");
        $this->assertDirectoryDoesNotExist("{$this->scratch}/app/private/uploads/media");
        $this->assertDirectoryDoesNotExist("{$this->scratch}/app/private/uploads/backups");
    }

    public function test_clearing_the_cache_keeps_what_site_health_remembers(): void
    {
        Cache::forever('fixture.cached', 'stale');
        Cache::forever(HealthReport::HEARTBEAT_KEY, 123);
        Cache::forever(BackupRestoreCheck::CACHE_KEY, ['ok' => true]);
        Cache::forever(MediaTransfer::statusKey('blog'), ['state' => 'done']);

        $this->actingAsStaff($this->staff('translator'))->post(route('admin.health.clear-cache'))->assertForbidden();
        $this->assertSame('stale', Cache::get('fixture.cached'));

        $this->actingAsStaff($this->staff())->post(route('admin.health.clear-cache'))
            ->assertRedirect(route('admin.health.index'))->assertSessionHas('status', 'cache-cleared');

        $this->assertNull(Cache::get('fixture.cached'));
        $this->assertSame(123, Cache::get(HealthReport::HEARTBEAT_KEY));
        $this->assertSame(['ok' => true], Cache::get(BackupRestoreCheck::CACHE_KEY));
        $this->assertSame(['state' => 'done'], Cache::get(MediaTransfer::statusKey('blog')));
        $this->assertDatabaseHas('audit_logs', ['action' => 'operations.cache_cleared']);
    }
}
