<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\BlogCategory;
use App\Models\MemberProfile;
use App\Models\Post;
use App\Models\Property;
use App\Models\Task;
use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * DEMO DATA FOR LOCAL DEVELOPMENT AND SALES DEMOS ONLY.
 *
 * Everything here is fictional and labelled "(demo)": accounts on demo.example.test, a few
 * tasks, properties for sale and rent, blog posts, reviews and an announcement.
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

        $this->blog($admin);
        $this->properties($admin);

        foreach ([
            [$member, 'Demo Member', ['en' => 'Bought a villa in Riyadh (demo)', 'ar' => 'اشترى فيلا في الرياض (تجريبي)'], 'This is a sample review written for the demo: the team found us a villa within our budget. Replace it with real ones.', 5],
            [$other, 'Sample Customer', ['en' => 'Rented an apartment in Jeddah (demo)', 'ar' => 'استأجر شقة في جدة (تجريبي)'], 'Another fictional review: the viewing was booked the same day. Shown so the reviews section has content.', 4],
        ] as $index => [$user, $name, $title, $quote, $rating]) {
            $this->keep(Testimonial::query()->create([
                'user_id' => $user->id, 'status' => 'approved', 'author_name' => $name, 'author_title' => $title,
                'quote' => ['en' => $quote, 'ar' => 'مراجعة تجريبية خيالية لعرض قسم المراجعات. استبدلها بمراجعات حقيقية.'],
                'rating' => $rating, 'consent_confirmed' => true, 'is_published' => true, 'on_home' => true, 'sort_order' => $index + 1, 'locale' => null,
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
        $this->keep(MemberProfile::query()->create(['user_id' => $user->id, 'username' => $username, 'display_name' => $name, 'headline' => 'Demo account']));

        return $user;
    }

    private function blog(User $author): void
    {
        $guides = BlogCategory::query()->where('slug', 'guides')->first();
        $tips = BlogCategory::query()->where('slug', 'articles')->first();
        foreach ([
            ['en', $guides, 'first-home-checklist-demo', 'Buying your first home: a checklist (demo)', 'What to check before you make an offer.',
                "## Before you visit\n\nSet your budget, including fees, and decide the districts you want.\n\n## During the viewing\n\nCheck the water pressure, the air conditioning, signs of damp and the parking.\n\n## Before you sign\n\nAsk for the deed, check the advertising licence and agree everything in writing.\n\nThis is a sample article (demo data)."],
            ['en', $tips, 'before-you-rent-demo', 'Five things to check before you rent (demo)', 'Avoid surprises with a short list of questions for the owner.',
                "## The contract\n\nMake sure the lease is registered on the Ejar platform.\n\n## The payments\n\nAsk how the rent is paid and what the deposit covers.\n\n## The condition\n\nNote any damage before you move in, with pictures.\n\nThis is a sample article (demo data)."],
            ['ar', $guides, 'valuation-guide-demo', 'كيف تعرف قيمة عقارك؟ (تجريبي)', 'العوامل التي تؤثر في سعر العقار قبل البيع.',
                "## الموقع\n\nالحي والشارع والخدمات القريبة أهم ما يحدد السعر.\n\n## المساحة والعمر\n\nتؤثر مساحة الأرض والبناء وعمر العقار وحالته في قيمته.\n\n## السوق\n\nقارن بأسعار العقارات المشابهة المعروضة والمباعة مؤخرًا.\n\nهذا مقال تجريبي (بيانات تجريبية)."],
        ] as $index => [$locale, $category, $slug, $title, $excerpt, $body]) {
            $this->keep(Post::query()->create([
                'locale' => $locale, 'category_id' => $category?->id, 'slug' => $slug, 'title' => $title, 'body' => $body,
                'excerpt' => $excerpt, 'author_id' => $author->id, 'status' => 'published',
                'published_at' => now()->subDays(3 + $index), 'source' => 'manual', 'allow_comments' => true,
            ]));
        }
    }

    /**
     * Fictional properties for sale and for rent in Riyadh and Jeddah, with places on the map and
     * fictional photos on three, so the lists, filters and map have something to show.
     */
    private function properties(User $admin): void
    {
        $rows = [
            ['sale', 'villa', 'riyadh', 'al_malqa', 'Modern villa in Al Malqa (demo)', 'فيلا حديثة في الملقا (تجريبي)', 2950000, null, 420, 5, 6, 24.8152, 46.6105, ['parking', 'maid_room', 'driver_room', 'central_ac', 'roof'], true],
            ['sale', 'apartment', 'riyadh', 'al_narjis', 'Three-bedroom apartment in Al Narjis (demo)', 'شقة بثلاث غرف نوم في النرجس (تجريبي)', 890000, null, 165, 3, 3, 24.8401, 46.6702, ['parking', 'elevator', 'kitchen'], false],
            ['sale', 'land', 'riyadh', 'al_arid', 'Residential land in Al Arid (demo)', 'أرض سكنية في العارض (تجريبي)', 1200000, null, 625, null, null, 24.8603, 46.6304, [], false],
            ['rent', 'apartment', 'riyadh', 'al_olaya', 'Furnished apartment in Al Olaya (demo)', 'شقة مفروشة في العليا (تجريبي)', 65000, 'yearly', 120, 2, 2, 24.6907, 46.6851, ['parking', 'elevator', 'split_ac', 'kitchen', 'security'], true],
            ['rent', 'office', 'riyadh', 'al_sahafa', 'Office space in Al Sahafa (demo)', 'مكتب في الصحافة (تجريبي)', 8500, 'monthly', 90, null, 1, 24.8005, 46.6322, ['parking', 'elevator', 'central_ac'], false],
            ['sale', 'villa', 'jeddah', 'al_shati', 'Sea-view villa in Al Shati (demo)', 'فيلا مطلة على البحر في الشاطئ (تجريبي)', 4800000, null, 600, 6, 7, 21.5880, 39.1090, ['pool', 'garden', 'parking', 'maid_room', 'central_ac'], true],
            ['rent', 'villa', 'jeddah', 'obhur_north', 'Family villa in North Obhur (demo)', 'فيلا عائلية في أبحر الشمالية (تجريبي)', 140000, 'yearly', 450, 5, 5, 21.7602, 39.1201, ['garden', 'parking', 'annex'], false],
            ['rent', 'chalet', 'jeddah', 'obhur_north', 'Beach chalet in North Obhur (demo)', 'شاليه على البحر في أبحر الشمالية (تجريبي)', 1500, 'daily', 300, 3, 3, 21.7705, 39.1102, ['pool', 'kitchen', 'parking'], false],
        ];
        // Fictional photos for three of them (database/seeders/demo-images), the others show "no picture yet".
        $pictures = [
            'Modern villa in Al Malqa (demo)' => 'modern-villa.webp',
            'Furnished apartment in Al Olaya (demo)' => 'furnished-apartment.webp',
            'Sea-view villa in Al Shati (demo)' => 'sea-view-villa.webp',
        ];
        foreach ($rows as [$purpose, $type, $city, $district, $en, $ar, $price, $period, $area, $bedrooms, $bathrooms, $lat, $lng, $amenities, $featured]) {
            $property = Property::query()->create([
                'slug' => 'demo-'.Str::lower(Str::random(10)), 'purpose' => $purpose, 'type' => $type, 'status' => 'available',
                'title' => ['en' => $en, 'ar' => $ar],
                'description' => ['en' => 'A fictional listing shown for the demo. Replace it with your own properties.', 'ar' => 'إعلان وهمي للعرض التجريبي. استبدله بعقاراتك.'],
                'city' => $city, 'district' => $district, 'latitude' => $lat, 'longitude' => $lng,
                'price' => $price, 'rent_period' => $period, 'area' => $area, 'bedrooms' => $bedrooms, 'bathrooms' => $bathrooms,
                'living_rooms' => $bedrooms ? 1 : null, 'age_years' => $type === 'land' ? null : 3, 'street_width' => 20, 'facing' => 'north',
                'furnishing' => $purpose === 'rent' && $type === 'apartment' ? 'furnished' : null, 'amenities' => $amenities ?: null,
                'ad_license' => '71000'.random_int(10000, 99999), 'is_featured' => $featured, 'created_by' => $admin->id, 'published_at' => now()->subDays(random_int(1, 20)),
            ]);
            $property->refreshSlug();
            $this->keep($property);
            if (isset($pictures[$en])) {
                $path = 'properties/'.$property->id.'/'.Str::lower(Str::random(24)).'.webp';
                Storage::disk(Property::DISK)->put($path, (string) file_get_contents(database_path('seeders/demo-images/'.$pictures[$en])));
                $this->keep($property->images()->create(['path' => $path, 'sort_order' => 1]));
            }
        }
    }

    private function keep(Model $model): void
    {
        $this->created[$model::class][] = (int) $model->getKey();
    }
}
