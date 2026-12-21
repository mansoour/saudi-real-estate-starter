<?php

namespace Database\Seeders;

use App\Billing\FeatureCatalog;
use App\Enums\Permission;
use App\Models\BlogCategory;
use App\Models\Faq;
use App\Models\Feature;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Everything a fresh installation needs, safe to run in production and to run again (it
 * only adds what is missing): languages, roles and permissions, the features and their
 * allowances, blog categories, starter common questions
 * and who receives each staff alert. Allowances and texts are
 * placeholders: change them in administration (Features, FAQs, …) for your product.
 */
class ProductionSeeder extends Seeder
{
    /** Roles and their permissions; the owner has every permission. */
    public const ROLES = [
        'owner' => null,
        'content_editor' => ['admin.access', 'blog.manage', 'pages.manage', 'faqs.manage', 'knowledge.manage', 'testimonials.manage'],
        'support' => ['admin.access', 'chats.inbox', 'requests.manage', 'support.access', 'users.activity', 'users.live', 'users.view'],
        'billing' => ['admin.access', 'billing.manage', 'billing.view', 'features.manage'],
        'translator' => ['admin.access', 'translations.edit'],
        'property_manager' => ['admin.access', 'properties.manage', 'requests.manage'],
        'store_manager' => ['admin.access', 'store.view', 'store.orders', 'store.refunds', 'store.products', 'store.setup', 'billing.view'],
        'fulfilment' => ['admin.access', 'store.view', 'store.orders'],
    ];

    public function run(): void
    {
        $this->locales();
        $this->rolesAndPermissions();
        $this->features();
        $this->categories();
        $this->faqs();
        $this->staffAlerts();
    }

    private function locales(): void
    {
        foreach ([
            ['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'direction' => 'ltr', 'plural_forms' => 2, 'sort_order' => 1],
            ['code' => 'ar', 'name' => 'Arabic', 'native_name' => 'العربية', 'direction' => 'rtl', 'plural_forms' => 6, 'sort_order' => 2],
        ] as $locale) {
            DB::table('locales')->insertOrIgnore([...$locale, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function rolesAndPermissions(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Permission::cases() as $permission) {
            PermissionModel::findOrCreate($permission->value, 'web');
        }

        foreach (self::ROLES as $name => $permissions) {
            $role = Role::findOrCreate($name, 'web');
            $role->syncPermissions($permissions ?? array_map(fn (Permission $permission) => $permission->value, Permission::cases()));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Every feature in App\Billing\FeatureCatalog, with its name and each member's allowance
     * (null: unlimited); staff change them in Admin → Features.
     */
    private function features(): void
    {
        $features = [
            'languages' => [['en' => 'English and Arabic', 'ar' => 'العربية والإنجليزية'], null],
            'tasks' => [['en' => 'Tasks', 'ar' => 'المهام'], null],
            'ai_basic' => [['en' => 'AI help: explain and translate', 'ar' => 'مساعدة الذكاء الاصطناعي: شرح وترجمة'], 30],
            'ai_writing' => [['en' => 'AI writing', 'ar' => 'الكتابة بالذكاء الاصطناعي'], 10],
            'ai_review' => [['en' => 'AI review', 'ar' => 'المراجعة بالذكاء الاصطناعي'], 10],
            'chat_assistant' => [['en' => 'Personal assistant in chat', 'ar' => 'المساعد الشخصي في المحادثة'], 10],
            'export' => [['en' => 'Download your data', 'ar' => 'تنزيل بياناتك'], null],
        ];

        $order = 0;
        foreach (array_keys(FeatureCatalog::FEATURES) as $code) {
            [$name, $allowance] = $features[$code] ?? [['en' => $code, 'ar' => $code], null];
            Feature::query()->firstOrCreate(['code' => $code], [
                'name' => $name,
                'is_enabled' => true,
                'allowance' => $allowance,
                'sort_order' => ++$order,
            ]);
        }
    }

    private function categories(): void
    {
        foreach ([
            ['news', ['en' => 'Market news', 'ar' => 'أخبار السوق'], ['en' => 'Real estate news and market updates in Saudi Arabia.', 'ar' => 'أخبار العقار وتحديثات السوق في المملكة.']],
            ['guides', ['en' => 'Guides', 'ar' => 'أدلة'], ['en' => 'Buying, renting, selling and valuing property, step by step.', 'ar' => 'شراء العقار واستئجاره وبيعه وتقييمه، خطوة بخطوة.']],
            ['articles', ['en' => 'Tips', 'ar' => 'نصائح'], ['en' => 'Ideas and advice for owners, buyers and tenants.', 'ar' => 'أفكار ونصائح للملاك والمشترين والمستأجرين.']],
        ] as $index => [$slug, $name, $description]) {
            BlogCategory::query()->firstOrCreate(['slug' => $slug], ['name' => $name, 'description' => $description, 'sort_order' => $index + 1, 'is_visible' => true]);
        }

    }

    /** Starter questions for the help page and the home page, about buying, renting, listing and valuations: edit them in Admin > FAQs. */
    private function faqs(): void
    {
        if (Faq::query()->exists()) {
            return;
        }

        $faqs = [
            [['en' => 'How do I book a viewing?', 'ar' => 'كيف أحجز معاينة؟'], ['en' => 'Open the property, choose "Book a viewing", pick a day and time and leave your mobile number. A member of the team calls you to confirm the visit.', 'ar' => 'افتح صفحة العقار واختر "طلب معاينة"، ثم حدد اليوم والوقت واترك رقم جوالك. يتصل بك أحد أفراد الفريق لتأكيد الزيارة.']],
            [['en' => 'Are the listings checked?', 'ar' => 'هل العقارات موثّقة؟'], ['en' => 'Our team reviews every property before it is published, and each listing shows its REGA advertising licence number. Still check the deed and the property yourself before you pay or sign.', 'ar' => 'يراجع فريقنا كل عقار قبل نشره، ويظهر في كل إعلان رقم ترخيصه من الهيئة العامة للعقار. ومع ذلك تحقق من الصك والعقار بنفسك قبل الدفع أو التوقيع.']],
            [['en' => 'I cannot find what I want. Can you look for me?', 'ar' => 'لم أجد ما أبحث عنه، هل تبحثون لي؟'], ['en' => 'Yes. Use "Request a property" with the type, city and budget you want. We search our listings and our network and call you with what matches.', 'ar' => 'نعم. استخدم "اطلب عقار" وحدد النوع والمدينة والميزانية، فنبحث في عقاراتنا وشبكتنا ونتصل بك بما يناسبك.']],
            [['en' => 'How do I sell or rent out my property with you?', 'ar' => 'كيف أبيع عقاري أو أؤجره معكم؟'], ['en' => 'Use "List your property" to send its details and pictures. Our team reviews it, calls you to agree on the details and publishes it with its advertising licence.', 'ar' => 'استخدم "اعرض عقارك" لإرسال تفاصيله وصوره. يراجعه فريقنا ويتصل بك للاتفاق على التفاصيل، ثم ينشره مع ترخيص الإعلان.']],
            [['en' => 'How does a valuation work?', 'ar' => 'كيف يتم تقييم العقار؟'], ['en' => 'Send a valuation request with the property type, city and the reason for the valuation. We call you, arrange a visit if one is needed and give you our estimate of its value.', 'ar' => 'أرسل طلب تقييم بنوع العقار والمدينة وسبب التقييم. نتصل بك ونرتّب زيارة إن لزم الأمر، ثم نقدّم لك تقديرنا لقيمته.']],
            [['en' => 'How do I contact you?', 'ar' => 'كيف أتواصل معكم؟'], ['en' => 'Use the contact page, call us or message us on WhatsApp. We usually reply the same working day.', 'ar' => 'استخدم صفحة التواصل، أو اتصل بنا، أو راسلنا على واتساب. نرد عادة في يوم العمل نفسه.']],
        ];
        foreach ($faqs as $index => [$question, $answer]) {
            // The first and last on the help page only; the four in between on the home page too.
            Faq::query()->create(['question' => $question, 'answer' => $answer, 'on_home' => $index > 0 && $index < count($faqs) - 1, 'is_published' => true, 'sort_order' => $index + 1]);
        }
    }

    /** Who receives each staff alert until staff change it (Admin -> Staff alerts). */
    private function staffAlerts(): void
    {
        $alerts = [
            'staff_support_message' => [['owner', 'support'], true],
            'staff_property_request' => [['owner', 'property_manager', 'support'], true],
            'staff_ad_licences' => [['owner', 'property_manager'], true],
            'staff_new_member' => [['owner', 'support'], false],
            'staff_partner_application' => [['owner', 'billing'], true], 'staff_partner_payout_request' => [['owner', 'billing'], true],
            'staff_payment_receipt' => [['owner', 'billing', 'store_manager'], true],
            'staff_blog_comment' => [['owner', 'content_editor'], true],
            'staff_email_failed' => [['owner'], false],
            'staff_health_failing' => [['owner'], true], 'staff_new_review' => [['owner', 'content_editor'], true],
            'staff_chat_message' => [['owner', 'support'], false], 'staff_knowledge_review' => [['owner', 'content_editor'], false],
            'staff_new_order' => [['owner', 'store_manager', 'fulfilment'], true], 'staff_order_paid_late' => [['owner', 'store_manager'], true],
            'staff_manual_delivery' => [['owner', 'store_manager', 'fulfilment'], true], 'staff_order_request' => [['owner', 'store_manager'], true],
            'staff_low_stock' => [['owner', 'store_manager'], true], 'staff_product_review' => [['owner', 'store_manager'], false],
        ];
        foreach ($alerts as $type => [$roles, $email]) {
            DB::table('staff_alert_settings')->insertOrIgnore([
                'type' => $type, 'is_enabled' => true, 'roles' => json_encode($roles), 'in_app' => true, 'email' => $email, 'telegram' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
