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
            ['news', ['en' => 'News', 'ar' => 'الأخبار'], ['en' => 'What is new in the product.', 'ar' => 'الجديد في المنتج.']],
            ['guides', ['en' => 'Guides', 'ar' => 'الأدلة'], ['en' => 'How to get the most out of it, step by step.', 'ar' => 'كيف تستفيد منه أكثر، خطوة بخطوة.']],
            ['articles', ['en' => 'Articles', 'ar' => 'المقالات'], ['en' => 'Ideas, tips and stories.', 'ar' => 'أفكار ونصائح وقصص.']],
        ] as $index => [$slug, $name, $description]) {
            BlogCategory::query()->firstOrCreate(['slug' => $slug], ['name' => $name, 'description' => $description, 'sort_order' => $index + 1, 'is_visible' => true]);
        }

    }

    /** Starter questions for the help page and the home page: placeholders to replace with your own. */
    private function faqs(): void
    {
        if (Faq::query()->exists()) {
            return;
        }

        $faqs = [
            [['en' => 'What is this product?', 'ar' => 'ما هذا المنتج؟'], ['en' => 'A short description of what your product does and who it is for. Edit this answer in Admin -> FAQs.', 'ar' => 'وصف قصير لما يقدمه منتجك ولمن هو. عدّل هذه الإجابة من الإدارة -> الأسئلة الشائعة.']],
            [['en' => 'Is there a free plan?', 'ar' => 'هل توجد خطة مجانية؟'], ['en' => 'Yes. The free plan lets you try the main features, and you can upgrade at any time from the pricing page.', 'ar' => 'نعم. تتيح لك الخطة المجانية تجربة المزايا الأساسية، ويمكنك الترقية في أي وقت من صفحة الأسعار.']],
            [['en' => 'How do I pay?', 'ar' => 'كيف أدفع؟'], ['en' => 'You can pay online by card or by bank transfer. Each payment comes with an invoice in your account.', 'ar' => 'يمكنك الدفع إلكترونيًا بالبطاقة أو بالتحويل البنكي. ولكل دفعة فاتورة في حسابك.']],
            [['en' => 'Can I cancel?', 'ar' => 'هل يمكنني الإلغاء؟'], ['en' => 'Yes. Your plan stays active until the end of the period you paid for. See the refund policy for details.', 'ar' => 'نعم. تبقى خطتك فعّالة حتى نهاية المدة المدفوعة. راجع سياسة الاسترداد للتفاصيل.']],
            [['en' => 'Is my data safe?', 'ar' => 'هل بياناتي آمنة؟'], ['en' => 'We keep only what the service needs, protect it, and you can download or delete your data at any time from your account.', 'ar' => 'نحتفظ فقط بما تحتاجه الخدمة ونحميه، ويمكنك تنزيل بياناتك أو حذفها في أي وقت من حسابك.']],
            [['en' => 'How do I contact support?', 'ar' => 'كيف أتواصل مع الدعم؟'], ['en' => 'Use the contact page or write to us by email. We reply as soon as we can.', 'ar' => 'استخدم صفحة التواصل أو راسلنا بالبريد الإلكتروني، وسنرد في أقرب وقت.']],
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
