<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\BlogCategory;
use App\Models\Coupon;
use App\Models\LicenseKey;
use App\Models\MemberProfile;
use App\Models\Post;
use App\Models\Product;
use App\Models\Property;
use App\Models\ShippingZone;
use App\Models\StoreBrand;
use App\Models\StoreCarrier;
use App\Models\StoreCategory;
use App\Models\Task;
use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
        $this->store();
        $this->properties($admin);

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
        $this->keep(MemberProfile::query()->create(['user_id' => $user->id, 'username' => $username, 'display_name' => $name, 'headline' => 'Demo account']));

        return $user;
    }

    private function blog(User $author): void
    {
        $category = BlogCategory::query()->where('slug', 'guides')->first();
        foreach ([
            ['getting-started-demo', 'Getting started in five minutes (demo)', "## Create your account\n\nSign up, confirm your email and answer a few short questions.\n\n## Add your first task\n\nOpen the app, choose Tasks and add one.\n\nThis is a sample article (demo data)."],
            ['getting-in-touch-demo', 'How to get in touch (demo)', '## Write to us

Use the contact page and we reply as soon as we can.

## Chat with us

WhatsApp and Telegram work too.

This is a sample article (demo data).'],
        ] as [$slug, $title, $body]) {
            $this->keep(Post::query()->create([
                'locale' => 'en', 'category_id' => $category?->id, 'slug' => $slug, 'title' => $title, 'body' => $body,
                'excerpt' => 'A sample article for the demo.', 'author_id' => $author->id, 'status' => 'published',
                'published_at' => now()->subDays(3), 'source' => 'manual', 'allow_comments' => true,
            ]));
        }
    }

    /**
     * A small fictional shop: categories, a brand, shipping in Saudi Arabia with a carrier, a
     * T-shirt with sizes and colours, a tote bag, an online course (instant text), a gift card
     * (license keys) and a coupon. Pictures are left for you to add.
     */
    private function store(): void
    {
        $clothing = StoreCategory::query()->create(['slug' => 'demo-clothing', 'name' => ['en' => 'Clothing (demo)', 'ar' => 'ملابس (تجريبي)'], 'sort_order' => 1]);
        $bags = StoreCategory::query()->create(['slug' => 'demo-bags', 'name' => ['en' => 'Bags (demo)', 'ar' => 'حقائب (تجريبي)'], 'sort_order' => 2]);
        $digital = StoreCategory::query()->create(['slug' => 'demo-digital', 'name' => ['en' => 'Digital (demo)', 'ar' => 'رقمي (تجريبي)'], 'sort_order' => 3]);
        $brand = StoreBrand::query()->create(['slug' => 'demo-brand', 'name' => ['en' => 'Fictional Goods (demo)', 'ar' => 'منتجات خيالية (تجريبي)']]);
        foreach ([$clothing, $bags, $digital, $brand] as $model) {
            $this->keep($model);
        }

        $carrier = StoreCarrier::query()->create(['name' => 'Fictional Express (demo)', 'tracking_url' => 'https://tracking.example.test/?number={number}']);
        $zone = ShippingZone::query()->create(['name' => ['en' => 'Saudi Arabia (demo)', 'ar' => 'السعودية (تجريبي)'], 'countries' => ['SA']]);
        $zone->methods()->create(['store_carrier_id' => $carrier->id, 'name' => ['en' => 'Standard delivery', 'ar' => 'توصيل عادي'], 'rate_type' => 'flat', 'price' => 25, 'free_over' => 300, 'min_days' => 2, 'max_days' => 4, 'cod_allowed' => true, 'cod_fee' => 10]);
        $zone->methods()->create(['store_carrier_id' => $carrier->id, 'name' => ['en' => 'Express', 'ar' => 'سريع'], 'rate_type' => 'weight', 'price' => 40, 'per_kg' => 5, 'min_days' => 1, 'max_days' => 1]);
        $this->keep($carrier);
        $this->keep($zone);

        $shirt = Product::query()->create([
            'type' => Product::PHYSICAL, 'status' => 'active', 'slug' => 'demo-cotton-t-shirt', 'category_id' => $clothing->id, 'brand_id' => $brand->id, 'sku' => 'DEMO-TEE',
            'name' => ['en' => 'Cotton T-shirt (demo)', 'ar' => 'قميص قطني (تجريبي)'],
            'summary' => ['en' => 'A fictional T-shirt for the demo shop.', 'ar' => 'قميص خيالي للمتجر التجريبي.'],
            'description' => ['en' => "Soft cotton, regular fit.\n\n- Machine washable\n- Demo product", 'ar' => "قطن ناعم بمقاس عادي.\n\n- قابل للغسل\n- منتج تجريبي"],
            'price' => 79, 'compare_at_price' => 99, 'weight_grams' => 250, 'track_stock' => true, 'is_featured' => true, 'published_at' => now(),
        ]);
        $size = $shirt->options()->create(['name' => ['en' => 'Size', 'ar' => 'المقاس'], 'sort_order' => 0]);
        $colour = $shirt->options()->create(['name' => ['en' => 'Colour', 'ar' => 'اللون'], 'sort_order' => 1]);
        $sizes = collect([['S', 'صغير'], ['M', 'وسط'], ['L', 'كبير']])->map(fn ($v, $i) => $size->values()->create(['value' => ['en' => $v[0], 'ar' => $v[1]], 'sort_order' => $i]));
        $colours = collect([['Sand', 'رملي'], ['Navy', 'كحلي']])->map(fn ($v, $i) => $colour->values()->create(['value' => ['en' => $v[0], 'ar' => $v[1]], 'sort_order' => $i]));
        foreach ($sizes as $s) {
            foreach ($colours as $c) {
                $shirt->variants()->create(['option_value_ids' => [$s->id, $c->id], 'sku' => 'DEMO-TEE-'.$s->value['en'].'-'.strtoupper(substr($c->value['en'], 0, 3)), 'stock' => 8, 'is_active' => true]);
            }
        }

        $tote = Product::query()->create([
            'type' => Product::PHYSICAL, 'status' => 'active', 'slug' => 'demo-canvas-tote', 'category_id' => $bags->id, 'brand_id' => $brand->id, 'sku' => 'DEMO-TOTE',
            'name' => ['en' => 'Canvas tote bag (demo)', 'ar' => 'حقيبة قماشية (تجريبي)'], 'summary' => ['en' => 'A fictional tote bag.', 'ar' => 'حقيبة خيالية.'],
            'price' => 45, 'weight_grams' => 400, 'track_stock' => true, 'stock' => 3, 'published_at' => now(),
        ]);

        $course = Product::query()->create([
            'type' => Product::DIGITAL, 'status' => 'active', 'slug' => 'demo-online-course', 'category_id' => $digital->id, 'delivery_mode' => 'text', 'track_stock' => false,
            'name' => ['en' => 'Online course (demo)', 'ar' => 'دورة إلكترونية (تجريبي)'], 'summary' => ['en' => 'Access details arrive by email after paying.', 'ar' => 'تصلك بيانات الدخول بالبريد بعد الدفع.'],
            'delivery_text' => ['en' => "Your course is at https://course.example.test (demo).\nSign in with the email you ordered with.", 'ar' => "دورتك على https://course.example.test (تجريبي).\nسجّل الدخول بالبريد الذي طلبت به."],
            'price' => 149, 'is_featured' => true, 'published_at' => now(),
        ]);

        $gift = Product::query()->create([
            'type' => Product::DIGITAL, 'status' => 'active', 'slug' => 'demo-gift-card', 'category_id' => $digital->id, 'delivery_mode' => 'keys', 'track_stock' => false,
            'name' => ['en' => 'Gift card 100 (demo)', 'ar' => 'بطاقة هدية 100 (تجريبي)'], 'summary' => ['en' => 'Its code is emailed the moment it is paid.', 'ar' => 'يصلك رمزها بالبريد فور الدفع.'],
            'price' => 100, 'is_taxable' => false, 'published_at' => now(),
        ]);
        foreach (['DEMO-GIFT-0001', 'DEMO-GIFT-0002', 'DEMO-GIFT-0003'] as $code) {
            LicenseKey::query()->create(['product_id' => $gift->id, 'code' => $code, 'code_hash' => LicenseKey::hash($code)]);
        }
        foreach ([$shirt, $tote, $course, $gift] as $product) {
            $this->keep($product);
        }

        $this->keep(Coupon::query()->create(['code' => 'DEMO10', 'description' => 'Demo coupon (fictional)', 'type' => 'percent', 'value' => 10, 'max_uses_per_customer' => 1]));
    }

    /**
     * Fictional properties for sale and for rent in Riyadh and Jeddah, with places on the map and no
     * pictures (add your own), so the lists, filters and map have something to show.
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
        }
    }

    private function keep(Model $model): void
    {
        $this->created[$model::class][] = (int) $model->getKey();
    }
}
