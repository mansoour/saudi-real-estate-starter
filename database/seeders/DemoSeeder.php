<?php

namespace Database\Seeders;

use App\Models\BlogCategory;
use App\Models\MemberProfile;
use App\Models\PaymentAccount;
use App\Models\Post;
use App\Models\Project;
use App\Models\Property;
use App\Models\PropertyRequest;
use App\Models\User;
use App\Services\Properties\PropertyRequests;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * DEMO DATA FOR LOCAL DEVELOPMENT AND SALES DEMOS ONLY.
 *
 * Everything here is fictional: accounts on demo.example.test, a showcase of properties for sale and rent in
 * Riyadh, Jeddah, Khobar, Dammam and Bisha with their photos (database/seeders/demo-images), and blog posts. Reviews are
 * left to the illustrative cards the home page shows until real ones are published. Refuses to run in production. Every row it creates is recorded under the `demo_data`
 * setting, so `php artisan saas:remove-sample-data` removes exactly these and nothing else.
 *
 * Sign in as admin@demo.example.test (owner) or member@demo.example.test, password "password". The demo
 * admin also has requests of every kind (a viewing, a wanted property, valuations paid, waiting and refunded)
 * and a property they listed that went up straight away, to see My requests and Payments filled in.
 */
class DemoSeeder extends Seeder
{
    /** The setting that lists every demo row: model class => ids. */
    public const SETTING = 'demo_data';

    public const PASSWORD = 'password';

    /** The listings the home page features. */
    private const FEATURED = ['Classic villa in Hittin', 'New villa in Al Qirawan', 'Corner villa in Al Yasmin'];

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
        $this->user('Demo Member', 'member@demo.example.test', 'demo_member');
        $this->user('Sample Customer', 'customer@demo.example.test', 'sample_customer');

        $this->blog($admin);
        $this->properties($admin);
        $this->requests($admin);
        $this->projects($admin);
        $this->compound($admin);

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
            ['en', $guides, 'first-home-checklist', 'Buying your first home: a checklist', 'What to check before you make an offer.',
                "## Before you visit\n\nSet your budget, including fees, and decide the districts you want.\n\n## During the viewing\n\nCheck the water pressure, the air conditioning, signs of damp and the parking.\n\n## Before you sign\n\nAsk for the deed, check the advertising licence and agree everything in writing."],
            ['en', $tips, 'before-you-rent', 'Five things to check before you rent', 'Avoid surprises with a short list of questions for the owner.',
                "## The contract\n\nMake sure the lease is registered on the Ejar platform.\n\n## The payments\n\nAsk how the rent is paid and what the deposit covers.\n\n## The condition\n\nNote any damage before you move in, with pictures."],
        ] as $index => [$locale, $category, $slug, $title, $excerpt, $body]) {
            $this->keep(Post::query()->create([
                'locale' => $locale, 'category_id' => $category?->id, 'slug' => $slug, 'title' => $title, 'body' => $body,
                'excerpt' => $excerpt, 'author_id' => $author->id, 'status' => 'published',
                'published_at' => now()->subDays(3 + $index), 'source' => 'manual', 'allow_comments' => true,
            ]));
        }
    }

    /**
     * A showcase of fictional listings for sale and for rent, each with its own photos, a place on
     * the map and the details a real listing has, so the lists, filters, map and city pages look
     * as they will with real properties.
     */
    private function properties(User $admin): void
    {
        // [purpose, type, city, district, title en, title ar, price, rent period, area, bedrooms, bathrooms, lat, lng, amenities, (unused), age, condition, photos, description en, description ar]; FEATURED picks the home page's.
        $rows = [
            ['sale', 'villa', 'riyadh', 'al_malqa', 'Modern villa in Al Malqa', 'فيلا حديثة في الملقا', 3950000, null, 450, 5, 6, 24.8152, 46.6105, ['parking', 'maid_room', 'driver_room', 'central_ac', 'roof', 'garden'], true, 2, 'new_occupied', ['modern-villa.webp', 'majlis.webp'],
                'A two-storey villa on a quiet street in Al Malqa, finished in travertine with a private garden, a family majlis and a roof terrace. Five bedrooms with their own bathrooms, maid and driver rooms, and a two-car garage.',
                'فيلا من دورين في شارع هادئ بحي الملقا، بواجهة من الترافرتين وحديقة خاصة ومجلس عائلي وسطح. خمس غرف نوم بحماماتها، وغرفتا خادمة وسائق، ومواقف لسيارتين.'],
            ['sale', 'villa', 'jeddah', 'al_shati', 'Sea-view villa in Al Shati', 'فيلا مطلة على البحر في الشاطئ', 9500000, null, 850, 6, 7, 21.5880, 39.1090, ['pool', 'garden', 'parking', 'maid_room', 'central_ac', 'balcony'], true, 4, 'used', ['sea-view-villa.webp', 'sea-view-villa-pool.webp'],
                'A seafront villa in Al Shati with a private pool, landscaped garden and wide terraces looking over the Red Sea. Six bedrooms, two living rooms and staff quarters.',
                'فيلا على الواجهة البحرية في حي الشاطئ، بمسبح خاص وحديقة منسقة وجلسات واسعة تطل على البحر الأحمر. ست غرف نوم وصالتان وملحق للعاملين.'],
            ['rent', 'apartment', 'riyadh', 'al_olaya', 'Furnished apartment in Al Olaya', 'شقة مفروشة في العليا', 85000, 'yearly', 140, 2, 2, 24.6907, 46.6851, ['parking', 'elevator', 'split_ac', 'kitchen', 'security', 'balcony'], true, 3, 'used', ['furnished-apartment.webp', 'apartment-living.webp'],
                'A fully furnished two-bedroom apartment close to Kingdom Centre, with a fitted kitchen, a balcony and covered parking. Ready to move in.',
                'شقة مفروشة بالكامل من غرفتي نوم قرب برج المملكة، بمطبخ راكب وشرفة وموقف مظلل. جاهزة للسكن.'],
            ['sale', 'duplex', 'riyadh', 'al_narjis', 'Duplex in Al Narjis', 'دوبلكس في النرجس', 2250000, null, 312, 4, 5, 24.8401, 46.6702, ['parking', 'central_ac', 'roof', 'maid_room'], true, 1, 'new_unoccupied', ['duplex-narjis.webp'],
                'A new duplex in Al Narjis with a private entrance, four bedrooms and a roof annex, close to schools and the King Salman Road.',
                'دوبلكس جديد في النرجس بمدخل مستقل وأربع غرف نوم وملحق علوي، قريب من المدارس وطريق الملك سلمان.'],
            ['sale', 'villa', 'riyadh', 'hittin', 'Classic villa in Hittin', 'فيلا كلاسيكية في حطين', 4600000, null, 500, 6, 6, 24.7680, 46.6040, ['parking', 'maid_room', 'driver_room', 'central_ac', 'annex', 'garden'], false, 6, 'used', ['classic-villa.webp'],
                'A classic two-storey villa in Hittin with arched windows, a large majlis, an outdoor annex and a garage, on a 25-metre street.',
                'فيلا كلاسيكية من دورين في حطين بنوافذ مقوسة ومجلس واسع وملحق خارجي وكراج، على شارع بعرض 25 مترًا.'],
            ['sale', 'villa', 'riyadh', 'al_yasmin', 'Corner villa in Al Yasmin', 'فيلا زاوية في الياسمين', 2950000, null, 400, 5, 5, 24.8270, 46.6420, ['parking', 'maid_room', 'split_ac', 'roof'], false, 8, 'used', ['corner-villa.webp'],
                'A corner villa in Al Yasmin on two streets, with a mature garden, a garage and a roof room. Well kept and ready for a family.',
                'فيلا زاوية في الياسمين على شارعين، بحديقة وكراج وغرفة سطح. محافظ عليها وجاهزة لعائلة.'],
            ['rent', 'townhouse', 'dammam', 'al_shatea', 'Townhouse in Al Shatea', 'تاون هاوس في الشاطئ', 75000, 'yearly', 260, 3, 4, 26.4490, 50.1110, ['parking', 'split_ac', 'kitchen', 'roof'], true, 2, 'used', ['townhouse.webp'],
                'A three-bedroom townhouse in Al Shatea, Dammam, with a covered car port and a roof terrace, minutes from the corniche.',
                'تاون هاوس من ثلاث غرف نوم في حي الشاطئ بالدمام، بمظلة سيارة وسطح، على بعد دقائق من الكورنيش.'],
            ['sale', 'villa', 'riyadh', 'al_qirawan', 'New villa in Al Qirawan', 'فيلا جديدة في القيروان', 2100000, null, 360, 4, 5, 24.8560, 46.5760, ['parking', 'maid_room', 'central_ac'], false, 0, 'new_unoccupied', ['new-villa.webp'],
                'A newly built villa in Al Qirawan, never lived in, with four bedrooms, a maid room and a private entrance gate.',
                'فيلا جديدة لم تُسكن في القيروان، بأربع غرف نوم وغرفة خادمة وبوابة مدخل خاصة.'],
            ['sale', 'land', 'riyadh', 'al_arid', 'Residential plot in Al Arid', 'أرض سكنية في العارض', 1260000, null, 600, null, null, 24.8603, 46.6304, [], false, null, null, ['land-plot.webp'],
                'A 600 square metre residential plot in Al Arid, on a paved 20-metre street with power and water connected.',
                'أرض سكنية بمساحة 600 متر مربع في العارض، على شارع مسفلت بعرض 20 مترًا، والكهرباء والمياه واصلة.'],
            ['sale', 'building', 'khobar', 'al_rakah', 'Residential building in Al Rakah', 'عمارة سكنية في الراكة', 6800000, null, 900, null, 16, 26.3610, 50.1930, ['parking', 'elevator', 'split_ac', 'security'], false, 5, 'used', ['residential-building.webp'],
                'A fully let residential building in Al Rakah with eight apartments, an elevator and covered parking, bringing a steady yearly income.',
                'عمارة سكنية مؤجرة بالكامل في الراكة، تضم ثماني شقق ومصعدًا ومواقف مظللة، بدخل سنوي ثابت.'],
            ['rent', 'office', 'riyadh', 'al_olaya', 'Office with a city view in Al Olaya', 'مكتب بإطلالة على المدينة في العليا', 190000, 'yearly', 220, null, 2, 24.6950, 46.6830, ['parking', 'elevator', 'central_ac', 'security'], false, 4, 'used', ['office-olaya.webp'],
                'A fitted office on a high floor in Al Olaya, with a meeting room, open workspace and a view over the city skyline.',
                'مكتب مجهز في دور مرتفع بالعليا، بغرفة اجتماعات ومساحة عمل مفتوحة وإطلالة على أفق المدينة.'],
            ['rent', 'shop', 'riyadh', 'al_olaya', 'Shop on a main street in Al Olaya', 'محل على شارع رئيسي في العليا', 220000, 'yearly', 120, null, 1, 24.6980, 46.6870, ['parking'], false, 3, 'used', ['shops-olaya.webp'],
                'A street-front shop in Al Olaya with a full glass front and parking in front, suited to a café or retail brand.',
                'محل بواجهة زجاجية كاملة على شارع رئيسي في العليا، مع مواقف أمامه، يناسب مقهى أو علامة تجارية.'],
            ['sale', 'villa', 'riyadh', 'al_nakheel', 'Najdi-style villa in Al Nakheel', 'فيلا بطراز نجدي في النخيل', 5600000, null, 625, 6, 7, 24.7480, 46.6320, ['parking', 'garden', 'maid_room', 'driver_room', 'central_ac', 'annex'], true, 3, 'used', ['najdi-villa.webp'],
                'A villa in the Najdi style in Al Nakheel, with carved wooden doors, a courtyard garden and a separate guest majlis.',
                'فيلا بالطراز النجدي في النخيل، بأبواب خشبية منقوشة وحديقة داخلية ومجلس ضيوف مستقل.'],
            ['sale', 'villa', 'bisha', 'al_nakheel', 'Villa with a palm garden in Bisha', 'فيلا بحديقة نخيل في بيشة', 1850000, null, 700, 5, 6, 20.0140, 42.6090, ['parking', 'garden', 'pool', 'maid_room', 'split_ac'], false, 3, 'used', ['bisha-villa.webp'],
                'A stone villa in Al Nakheel, Bisha, on a large plot with a palm garden, a private pool and a covered majlis facing the mountains.',
                'فيلا حجرية في حي النخيل ببيشة، على أرض واسعة بحديقة نخيل ومسبح خاص ومجلس مطل على الجبال.'],
            ['sale', 'villa', 'riyadh', 'al_sahafa', 'Family villa in Al Sahafa', 'فيلا عائلية في الصحافة', 2750000, null, 375, 5, 5, 24.8005, 46.6322, ['parking', 'maid_room', 'split_ac', 'roof'], false, 2, 'new_occupied', ['villa-front.webp'],
                'A family villa in Al Sahafa with a garage, five bedrooms and a roof terrace, near the Northern Ring Road.',
                'فيلا عائلية في الصحافة بكراج وخمس غرف نوم وسطح، قرب الطريق الدائري الشمالي.'],
        ];
        foreach ($rows as $index => [$purpose, $type, $city, $district, $en, $ar, $price, $period, $area, $bedrooms, $bathrooms, $lat, $lng, $amenities, , $age, $condition, $photos, $aboutEn, $aboutAr]) {
            $residential = in_array($type, ['villa', 'apartment', 'duplex', 'townhouse'], true);
            $property = Property::query()->create([
                'slug' => 'showcase-'.Str::lower(Str::random(10)), 'purpose' => $purpose, 'type' => $type, 'status' => 'available',
                'title' => ['en' => $en, 'ar' => $ar],
                'description' => ['en' => $aboutEn, 'ar' => $aboutAr],
                'city' => $city, 'district' => $district, 'latitude' => $lat, 'longitude' => $lng,
                'price' => $price, 'rent_period' => $period, 'area' => $area, 'bedrooms' => $bedrooms, 'bathrooms' => $bathrooms,
                'living_rooms' => $residential ? 2 : null, 'age_years' => $age, 'street_width' => [15, 20, 25, 30][$index % 4], 'facing' => ['north', 'east', 'south', 'west', 'north_east'][$index % 5],
                'furnishing' => $purpose === 'rent' && $type === 'apartment' ? 'furnished' : null, 'amenities' => $amenities ?: null,
                'usage' => in_array($type, ['office', 'shop'], true) ? 'commercial' : 'residential', 'condition' => $condition,
                'utilities' => ['electricity', 'water', 'sewage', 'paved_street'], 'streets_count' => $en === 'Corner villa in Al Yasmin' ? 2 : 1,
                'ad_license' => (string) (7100000000 + $index * 37919 + 1201), 'ad_license_expires_on' => now()->addMonths(6 + $index % 6)->toDateString(),
                'is_featured' => in_array($en, self::FEATURED, true), 'created_by' => $admin->id, 'published_at' => now()->subDays(1 + $index * 2),
            ]);
            $property->refreshSlug();
            $this->keep($property);
            foreach ($photos as $order => $photo) {
                $path = 'properties/'.$property->id.'/'.Str::lower(Str::random(24)).'.webp';
                Storage::disk(Property::DISK)->put($path, (string) file_get_contents(database_path('seeders/demo-images/'.$photo)));
                $this->keep($property->images()->create(['path' => $path, 'sort_order' => $order + 1]));
            }
        }
    }

    /**
     * The demo admin's own requests, as a member sees them in the app (My requests, Payments) and staff
     * in Admin > Requests: a viewing being followed up, a new wanted property, a valuation with its
     * deposit paid, one waiting for the transfer and one cancelled and refunded, and a listing that the
     * system put up at once (no staff approval needed).
     */
    private function requests(User $admin): void
    {
        $account = PaymentAccount::query()->active()->first() ?? PaymentAccount::query()->first();
        $villa = Property::query()->whereIn('id', $this->created[Property::class] ?? [])->where('title->en', 'Classic villa in Hittin')->first();
        $base = ['user_id' => $admin->id, 'name' => $admin->name, 'phone' => '0500000000', 'email' => $admin->email, 'locale' => 'en', 'payment_mode' => 'none'];

        $viewing = $this->request($base + [
            'kind' => 'viewing', 'status' => 'in_progress', 'property_id' => $villa?->id, 'preferred_date' => now()->addDays(2)->toDateString(), 'preferred_time' => 'evening',
            'message' => 'Demo request: I would like to see the villa this week after work.',
        ], now()->subDays(5), [['created', []], ['status', ['action' => 'start', 'status' => 'in_progress']]]);
        $viewing->forceFill(['assigned_to' => $admin->id, 'handled_at' => now()->subDays(4)])->save();

        $this->request($base + [
            'kind' => 'wanted', 'status' => 'new', 'message' => 'Demo request: a family apartment close to schools.',
            'details' => ['purpose' => 'rent', 'type' => 'apartment', 'city' => 'riyadh', 'district' => 'al_malqa', 'budget_min' => 60000, 'budget_max' => 90000, 'bedrooms' => 3],
        ], now()->subDay(), [['created', []]]);

        $valuation = ['kind' => 'valuation', 'payment_mode' => 'deposit', 'payment_amount' => 50, 'payment_total' => 2000, 'payment_account_id' => $account?->id];
        $this->request($valuation + $base + [
            'status' => 'in_progress', 'payment_status' => 'paid', 'paid_amount' => 50, 'paid_at' => now()->subDays(3), 'payment_reference' => 'DEMO-TRX-1042',
            'details' => ['purpose' => 'sale', 'type' => 'villa', 'city' => 'riyadh', 'district' => 'al_narjis', 'area' => 420],
            'message' => 'Demo request: a valuation before I put my villa on the market.',
        ], now()->subDays(4), [
            ['created', []],
            ['receipt_uploaded', ['account' => $account?->name() ?? '']],
            ['payment', ['action' => 'mark_paid', 'payment' => 'paid', 'amount' => '50', 'reference' => 'DEMO-TRX-1042']],
            ['status', ['action' => 'start', 'status' => 'in_progress']],
        ]);
        $this->request($valuation + $base + [
            'status' => 'new', 'payment_status' => 'pending',
            'details' => ['purpose' => 'sale', 'type' => 'apartment', 'city' => 'jeddah', 'district' => 'al_shati', 'area' => 180],
        ], now()->subHours(6), [['created', []]]);
        $this->request($valuation + $base + [
            'status' => 'cancelled', 'payment_status' => 'refunded', 'paid_amount' => 50, 'paid_at' => now()->subDays(20), 'refunded_amount' => 50, 'refunded_at' => now()->subDays(18),
            'details' => ['purpose' => 'sale', 'type' => 'land', 'city' => 'khobar', 'area' => 600],
        ], now()->subDays(21), [
            ['created', []],
            ['payment', ['action' => 'mark_paid', 'payment' => 'paid', 'amount' => '50']],
            ['status', ['action' => 'cancel', 'status' => 'cancelled', 'message' => 'Demo: cancelled before the visit, deposit returned.']],
            ['payment', ['action' => 'refund', 'payment' => 'refunded', 'amount' => '50']],
        ]);

        // The listing: sent by the demo admin as an owner, and listed straight away by the system.
        $listing = $this->request($base + [
            'kind' => 'listing', 'status' => 'completed', 'handled_at' => now()->subDays(6),
            'message' => 'Demo listing: a bright apartment on a quiet street, close to the metro.',
            'details' => ['purpose' => 'sale', 'type' => 'apartment', 'title' => 'Bright apartment in Al Yasmin', 'city' => 'riyadh', 'district' => 'al_yasmin', 'price' => 1150000,
                'area' => 175, 'bedrooms' => 3, 'bathrooms' => 3, 'living_rooms' => 1, 'floor' => 2, 'age_years' => 2, 'amenities' => ['parking', 'elevator', 'split_ac', 'kitchen']],
        ], now()->subDays(7), [['created', []]]);
        $property = app(PropertyRequests::class)->listingProperty($listing, $admin->id, publish: true);
        $this->keep($property);
        $path = 'properties/'.$property->id.'/'.Str::lower(Str::random(24)).'.webp';
        Storage::disk(Property::DISK)->put($path, (string) file_get_contents(database_path('seeders/demo-images/apartment-living.webp')));
        $this->keep($property->images()->create(['path' => $path, 'sort_order' => 1]));
        $listing->events()->create(['type' => 'listing_property', 'data' => ['property' => $property->reference(), 'listed' => true], 'user_id' => null, 'created_at' => now()->subDays(6)]);
    }

    /**
     * A land plan to show the projects pages: 40 plots of 625 and 700 m² in Al Qirawan, Riyadh, 21
     * available, 5 reserved and 14 sold, laid out in blocks (no plan picture), with two pictures.
     */
    private function projects(User $admin): void
    {
        $project = Project::query()->create([
            'slug' => 'al-ufuq-residential-plan',
            'kind' => 'land',
            'title' => ['ar' => 'مخطط الأفق السكني', 'en' => 'Al Ufuq Residential Plan'],
            'description' => [
                'ar' => 'مخطط سكني معتمد في حي القيروان شمال الرياض، 40 قطعة بمساحات 625 و700 م² على شوارع 15 و20 مترًا وطريق تجاري بعرض 36 مترًا. الخدمات واصلة لكل قطعة، وفي المخطط حديقة ومسجد، والصكوك جاهزة للإفراغ.',
                'en' => 'An approved residential plan in Al Qirawan, north Riyadh: 40 plots of 625 and 700 m² on 15 and 20 metre streets and a 36 metre commercial road. Every plot has its services connected, the plan has a park and a mosque, and the deeds are ready for transfer.',
            ],
            'features' => [
                'ar' => "كهرباء وماء وصرف صحي وألياف بصرية\nشوارع مسفلتة ومنارة\nحديقة ومسجد داخل المخطط\nقطع زاوية على شارعين\nدقائق من طريق الملك سلمان\nصكوك جاهزة للإفراغ",
                'en' => "Power, water, sewage and fibre\nPaved, lit streets\nA park and a mosque inside the plan\nCorner plots on two streets\nMinutes from King Salman Road\nDeeds ready for transfer",
            ],
            'city' => 'riyadh', 'district' => 'al_qirawan', 'latitude' => 24.8560, 'longitude' => 46.5760,
            // The plan grid: three blocks across, two rows; the last block holds the park and the mosque.
            'plan_layout' => Project::gridFromBlocks(['columns' => 3, 'rows' => 2, 'per_row' => 4, 'commercial' => true,
                'streets' => ['top' => 20, 'middle' => 20, 'side' => 15, 'bottom' => 36],
                'blocks' => [...array_fill(0, 5, ['top' => 'plots', 'bottom' => 'plots']), ['top' => 'park', 'bottom' => 'mosque']]]),
            'status' => 'published', 'published_at' => now()->subDays(3), 'created_by' => $admin->id,
        ]);
        $this->keep($project);

        $sold = [1, 2, 5, 9, 10, 13, 17, 18, 21, 25, 26, 33, 34, 37];
        $reserved = [3, 14, 22, 29, 38];
        foreach (range(1, 40) as $number) {
            $this->keep($project->plots()->create([
                'number' => (string) $number,
                'area' => in_array($number % 4, [0, 1], true) ? 700 : 625,
                'status' => in_array($number, $sold, true) ? 'sold' : (in_array($number, $reserved, true) ? 'reserved' : 'available'),
                'sort_order' => $number,
            ]));
        }
        foreach (['land-plot.webp', 'new-villa.webp'] as $order => $photo) {
            $path = 'projects/'.$project->id.'/images-'.Str::lower(Str::random(20)).'.webp';
            Storage::disk(Project::DISK)->put($path, (string) file_get_contents(database_path('seeders/demo-images/'.$photo)));
            $this->keep($project->images()->create(['path' => $path, 'sort_order' => $order + 1]));
        }
    }

    /**
     * A housing compound to show a development of homes: 24 villas of 300 and 360 m² in Al Narjis,
     * Riyadh, with prices, a clubhouse, a pool, a park, a playground, a mosque and parking.
     */
    private function compound(User $admin): void
    {
        $project = Project::query()->create([
            'slug' => 'narjis-oasis-compound',
            'kind' => 'residential',
            'title' => ['ar' => 'مجمع واحة النرجس السكني', 'en' => 'Narjis Oasis Residential Compound'],
            'description' => [
                'ar' => 'مجمع سكني مسوّر في حي النرجس شمال الرياض، يضم 24 فيلا دورين وملحق بمساحات أراضٍ 300 و360 م² ومسطحات بناء من 380 إلى 450 م². بوابة واحدة بحراسة على مدار الساعة، ونادٍ للسكان ومسبح وحديقة وملعب أطفال ومسجد ومواقف للزوار. التسليم جاهز مع ضمانات على الهيكل والتمديدات، والتمويل متاح من البنوك.',
                'en' => 'A gated compound in Al Narjis, north Riyadh: 24 two-storey villas with a roof annex on plots of 300 and 360 m², with 380 to 450 m² of built area. One guarded gate around the clock, a residents\' clubhouse, a pool, a park, a children\'s playground, a mosque and visitor parking. Ready to move in, with warranties on the structure and services, and bank finance available.',
            ],
            'features' => [
                'ar' => "مجمع مسوّر ببوابة وحراسة على مدار الساعة\n5 غرف نوم وصالة ومجلس وغرفة خادمة\nملحق علوي وسطح خاص لكل فيلا\nنادٍ للسكان ومسبح مشترك\nحديقة وملعب أطفال ومسجد داخل المجمع\nتكييف مركزي وعزل حراري ومائي\nضمان 10 سنوات على الهيكل وسنتين على التمديدات\nتمويل بنكي متاح ودفعة أولى ميسرة",
                'en' => "A gated compound with a guarded gate around the clock\nFive bedrooms, a living room, a majlis and a maid's room\nA roof annex and a private roof for every villa\nA residents' clubhouse and a shared pool\nA park, a playground and a mosque inside the compound\nCentral air conditioning and thermal and water insulation\nA 10-year structural warranty and two years on services\nBank finance available with an easy first payment",
            ],
            'city' => 'riyadh', 'district' => 'al_narjis', 'latitude' => 24.8432, 'longitude' => 46.6655,
            // Three blocks across, two rows; the clubhouse and pool sit in the middle of the top row, the
            // park and playground and the mosque and parking at the corners of the bottom row.
            'plan_layout' => Project::gridFromBlocks(['columns' => 3, 'rows' => 2, 'per_row' => 4, 'commercial' => false,
                'streets' => ['top' => 15, 'middle' => 12, 'side' => 12, 'bottom' => 20],
                'blocks' => [
                    ['top' => 'plots', 'bottom' => 'plots'], ['top' => 'clubhouse', 'bottom' => 'pool'], ['top' => 'plots', 'bottom' => 'plots'],
                    ['top' => 'park', 'bottom' => 'playground'], ['top' => 'plots', 'bottom' => 'plots'], ['top' => 'mosque', 'bottom' => 'parking'],
                ]]),
            'status' => 'published', 'published_at' => now()->subDay(), 'created_by' => $admin->id,
        ]);
        $this->keep($project);

        $sold = [1, 6, 9, 14, 20];
        $reserved = [4, 11, 17, 23];
        foreach (range(1, 24) as $number) {
            $corner = in_array($number % 4, [0, 1], true);
            $this->keep($project->plots()->create([
                'number' => (string) $number,
                'area' => $corner ? 360 : 300,
                'price' => $corner ? 2150000 : 1850000,
                'status' => in_array($number, $sold, true) ? 'sold' : (in_array($number, $reserved, true) ? 'reserved' : 'available'),
                'sort_order' => $number,
            ]));
        }
        foreach (['modern-villa.webp', 'villa-front.webp', 'duplex-narjis.webp', 'majlis.webp'] as $order => $photo) {
            $path = 'projects/'.$project->id.'/images-'.Str::lower(Str::random(20)).'.webp';
            Storage::disk(Project::DISK)->put($path, (string) file_get_contents(database_path('seeders/demo-images/'.$photo)));
            $this->keep($project->images()->create(['path' => $path, 'sort_order' => $order + 1]));
        }
    }

    /**
     * One demo request, made at $at, with its timeline (type, data) a minute apart from then on.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array{0: string, 1: array<string, mixed>}>  $events
     */
    private function request(array $attributes, Carbon $at, array $events): PropertyRequest
    {
        $request = PropertyRequest::query()->create($attributes);
        $request->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
        foreach ($events as $index => [$type, $data]) {
            $request->events()->create(['type' => $type, 'data' => $data ?: null, 'user_id' => null, 'created_at' => $at->copy()->addMinutes($index * 45)]);
        }
        $this->keep($request);

        return $request;
    }

    private function keep(Model $model): void
    {
        $this->created[$model::class][] = (int) $model->getKey();
    }
}
