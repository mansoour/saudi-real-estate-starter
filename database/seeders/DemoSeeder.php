<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\BlogCategory;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumThread;
use App\Models\MemberProfile;
use App\Models\Plan;
use App\Models\Post;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\Testimonial;
use App\Models\User;
use App\Services\Community\ForumService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * DEMO DATA FOR LOCAL DEVELOPMENT AND SALES DEMOS ONLY.
 *
 * Everything here is fictional and labelled "(demo)": accounts on demo.example.test, a few
 * tasks, a Pro subscription, blog posts, community threads, reviews and an announcement.
 * Refuses to run in production. Every row it creates is recorded under the `demo_data`
 * setting, so `php artisan saas:remove-sample-data` removes exactly these and nothing else.
 *
 * Sign in as admin@demo.example.test (owner) or member@demo.example.test, password "password".
 */
class DemoSeeder extends Seeder
{
    /** The setting that lists every demo row: model class => ids. */
    public const SETTING = 'demo_data';

    public const PASSWORD = 'password';

    /** @var array<class-string<Model>, list<int>> */
    private array $created = [];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder must not run in production.');
        }
        if (DB::table('settings')->where('key', self::SETTING)->exists()) {
            $this->command?->info('Demo data is already there (php artisan saas:remove-sample-data removes it).');

            return;
        }

        $admin = $this->user('Demo Admin', 'admin@demo.example.test', 'demo_admin');
        $admin->assignRole('owner');
        $member = $this->user('Demo Member (demo)', 'member@demo.example.test', 'demo_member');
        $other = $this->user('Sample Customer (demo)', 'customer@demo.example.test', 'sample_customer');

        foreach (['Write the welcome email (demo)', 'Invite two teammates (demo)', 'Try the AI assistant (demo)'] as $index => $title) {
            $this->keep(Task::query()->create(['user_id' => $member->id, 'title' => $title, 'completed_at' => $index === 0 ? now()->subDay() : null]));
        }

        if ($pro = Plan::query()->where('code', 'pro')->first()) {
            $this->keep(Subscription::query()->create([
                'user_id' => $other->id, 'plan_id' => $pro->id, 'status' => 'active', 'source' => 'manual', 'billing_period' => 'month',
                'starts_at' => now()->subWeek(), 'ends_at' => now()->addMonths(1)->subWeek(), 'notes' => 'Demo subscription (fictional).',
                'created_by' => $admin->id,
            ]));
        }

        $this->blog($admin);
        $this->community($admin, $member, $other);

        foreach ([
            [$member, 'Demo Member', ['en' => 'Small team lead (demo)', 'ar' => 'قائد فريق صغير (تجريبي)'], 'This is a sample review written for the demo. Replace it with real ones.', 5],
            [$other, 'Sample Customer', ['en' => 'Freelancer (demo)', 'ar' => 'مستقل (تجريبي)'], 'Another fictional review, shown so the reviews section has content.', 4],
        ] as $index => [$user, $name, $title, $quote, $rating]) {
            $this->keep(Testimonial::query()->create([
                'user_id' => $user->id, 'status' => 'approved', 'author_name' => $name, 'author_title' => $title,
                'quote' => ['en' => $quote, 'ar' => 'مراجعة تجريبية خيالية لعرض قسم المراجعات. استبدلها بمراجعات حقيقية.'],
                'rating' => $rating, 'consent_confirmed' => true, 'is_published' => true, 'on_home' => true, 'sort_order' => $index + 1, 'locale' => 'en',
            ]));
        }

        $this->keep(Announcement::query()->create([
            'title' => ['en' => 'Welcome to the demo', 'ar' => 'مرحبًا بك في النسخة التجريبية'],
            'body' => ['en' => 'This is a sample announcement (demo data).', 'ar' => 'هذا إعلان تجريبي (بيانات تجريبية).'],
            'audience' => 'all', 'created_by' => $admin->id, 'sent_at' => now()->subDays(2),
        ]));

        DB::table('settings')->updateOrInsert(['key' => self::SETTING], ['value' => json_encode($this->created), 'created_at' => now(), 'updated_at' => now()]);
        $this->command?->info('Demo data added. Sign in as admin@demo.example.test / '.self::PASSWORD.'.');
    }

    private function user(string $name, string $email, string $username): User
    {
        $user = User::query()->create([
            'name' => $name, 'email' => $email, 'password' => Hash::make(self::PASSWORD), 'locale' => 'en',
        ]);
        $user->forceFill(['email_verified_at' => now(), 'terms_accepted_at' => now(), 'password_set_at' => now()])->save();
        $this->keep($user);
        $this->keep(MemberProfile::query()->create(['user_id' => $user->id, 'username' => $username, 'display_name' => $name, 'visibility' => 'public', 'headline' => 'Demo account']));

        return $user;
    }

    private function blog(User $author): void
    {
        $category = BlogCategory::query()->where('slug', 'guides')->first();
        foreach ([
            ['getting-started-demo', 'Getting started in five minutes (demo)', "## Create your account\n\nSign up, confirm your email and answer a few short questions.\n\n## Add your first task\n\nOpen the app, choose Tasks and add one.\n\nThis is a sample article (demo data)."],
            ['choosing-a-plan-demo', 'Choosing the right plan (demo)', "## Start free\n\nThe free plan covers the basics.\n\n## Upgrade when you need more\n\nPro and Team add room and AI help.\n\nThis is a sample article (demo data)."],
        ] as [$slug, $title, $body]) {
            $this->keep(Post::query()->create([
                'locale' => 'en', 'category_id' => $category?->id, 'slug' => $slug, 'title' => $title, 'body' => $body,
                'excerpt' => 'A sample article for the demo.', 'author_id' => $author->id, 'status' => 'published',
                'published_at' => now()->subDays(3), 'source' => 'manual', 'allow_comments' => true,
            ]));
        }
    }

    private function community(User $admin, User $member, User $other): void
    {
        $forums = app(ForumService::class);
        $before = [ForumThread::class => (int) ForumThread::withTrashed()->max('id'), ForumPost::class => (int) ForumPost::withTrashed()->max('id')];

        if ($general = ForumCategory::query()->where('slug', 'general')->first()) {
            $thread = $forums->startThread($member, $general, 'Hello from the demo team', 'This is a sample thread (demo data). Say hello!');
            $forums->reply($other, $thread, 'Welcome! This reply is demo data too.');
        }
        if ($help = ForumCategory::query()->where('slug', 'help')->first()) {
            $thread = $forums->startThread($other, $help, 'How do I add a task? (demo)', 'A sample question for the demo.');
            $forums->reply($admin, $thread, 'Open the app and choose Tasks, then type the title and press Add. (demo)');
        }

        foreach ($before as $class => $maxId) {
            foreach ($class::withTrashed()->where('id', '>', $maxId)->pluck('id') as $id) {
                $this->created[$class][] = (int) $id;
            }
        }
    }

    private function keep(Model $model): void
    {
        $this->created[$model::class][] = (int) $model->getKey();
    }
}
