<?php

namespace Database\Seeders;

use App\Billing\FeatureCatalog;
use App\Enums\Permission;
use App\Models\BlogCategory;
use App\Models\ExtensionRemovalReason;
use App\Models\Faq;
use App\Models\Feature;
use App\Models\ForumCategory;
use App\Models\Plan;
use App\Models\UsagePack;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Everything a fresh installation needs, safe to run in production and to run again (it
 * only adds what is missing): languages, roles and permissions, the plan features and the
 * starter plans, extra-use packs, blog and forum categories, starter common questions,
 * the extension's removal reasons and who receives each staff alert. Prices and texts are
 * placeholders: change them in administration (Plans, FAQs, …) for your product.
 */
class ProductionSeeder extends Seeder
{
    /** Roles and their permissions; the owner has every permission. */
    public const ROLES = [
        'owner' => null,
        'content_editor' => ['admin.access', 'blog.manage', 'pages.manage', 'faqs.manage', 'knowledge.manage', 'testimonials.manage'],
        'support' => ['admin.access', 'chats.inbox', 'forums.moderate', 'support.access', 'users.activity', 'users.live', 'users.view'],
        'billing' => ['admin.access', 'billing.manage', 'billing.view', 'plans.manage'],
        'translator' => ['admin.access', 'translations.edit'],
        'store_manager' => ['admin.access', 'store.view', 'store.orders', 'store.refunds', 'store.products', 'store.setup', 'billing.view'],
        'fulfilment' => ['admin.access', 'store.view', 'store.orders'],
    ];

    public function run(): void
    {
        $this->locales();
        $this->rolesAndPermissions();
        $this->features();
        $this->plans();
        $this->usagePacks();
        $this->categories();
        $this->faqs();
        $this->removalReasons();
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

    /** Every feature in App\Billing\FeatureCatalog, with its name and the price of one extra use. */
    private function features(): void
    {
        $features = [
            'languages' => [['en' => 'English and Arabic', 'ar' => 'العربية والإنجليزية'], null],
            'tasks' => [['en' => 'Tasks', 'ar' => 'المهام'], null],
            'extension' => [['en' => 'Chrome extension', 'ar' => 'إضافة كروم'], null],
            'ai_basic' => [['en' => 'AI help: explain and translate', 'ar' => 'مساعدة الذكاء الاصطناعي: شرح وترجمة'], 0.50],
            'ai_writing' => [['en' => 'AI writing', 'ar' => 'الكتابة بالذكاء الاصطناعي'], null],
            'ai_review' => [['en' => 'AI review', 'ar' => 'المراجعة بالذكاء الاصطناعي'], null],
            'chat_assistant' => [['en' => 'Personal assistant in chat', 'ar' => 'المساعد الشخصي في المحادثة'], 0.30],
            'community_post' => [['en' => 'Post in the community', 'ar' => 'النشر في المجتمع'], null],
            'community_pictures' => [['en' => 'Pictures in community posts', 'ar' => 'الصور في مشاركات المجتمع'], null],
            'profile_comments' => [['en' => 'Comments on profiles', 'ar' => 'التعليقات على الملفات الشخصية'], null],
            'priority_support' => [['en' => 'Priority support', 'ar' => 'دعم بأولوية'], null],
            'export' => [['en' => 'Download your data', 'ar' => 'تنزيل بياناتك'], null],
        ];

        $order = 0;
        foreach (array_keys(FeatureCatalog::FEATURES) as $code) {
            [$name, $price] = $features[$code] ?? [['en' => $code, 'ar' => $code], null];
            Feature::query()->firstOrCreate(['code' => $code], [
                'name' => $name,
                'is_enabled' => true,
                'sort_order' => ++$order,
                'extra_use_price' => $price,
            ]);
        }
    }

    /**
     * Free (the default, with a one-month trial of its allowances), Pro (featured) and Team.
     * Allowances: null is unlimited; a feature left out is not in the plan.
     */
    private function plans(): void
    {
        $currency = (string) config('saas.currency', 'SAR');
        $plans = [
            'free' => [
                'name' => ['en' => 'Free', 'ar' => 'مجاني'],
                'description' => ['en' => 'Everything you need to get started.', 'ar' => 'كل ما تحتاجه للبدء.'],
                'is_free' => true, 'is_default' => true, 'is_featured' => false, 'prices' => null,
                'features' => ['languages' => null, 'tasks' => 20, 'extension' => null, 'ai_basic' => 5, 'chat_assistant' => 3, 'community_post' => null, 'community_pictures' => null, 'profile_comments' => null, 'export' => null],
            ],
            'pro' => [
                'name' => ['en' => 'Pro', 'ar' => 'برو'],
                'description' => ['en' => 'More room and AI help for people who use it every day.', 'ar' => 'مساحة أكبر ومساعدة ذكية لمن يستخدمه كل يوم.'],
                'is_free' => false, 'is_default' => false, 'is_featured' => true,
                'prices' => ['month' => ['price' => 19, 'active' => true], 'half_year' => ['price' => 99, 'active' => false], 'year' => ['price' => 179, 'active' => true]],
                'features' => ['languages' => null, 'tasks' => 500, 'extension' => null, 'ai_basic' => 100, 'ai_writing' => 30, 'ai_review' => 30, 'chat_assistant' => 30, 'community_post' => null, 'community_pictures' => null, 'profile_comments' => null, 'export' => null],
            ],
            'team' => [
                'name' => ['en' => 'Team', 'ar' => 'الفريق'],
                'description' => ['en' => 'No limits on tasks, the most AI help and priority support.', 'ar' => 'مهام بلا حدود وأكبر قدر من المساعدة الذكية ودعم بأولوية.'],
                'is_free' => false, 'is_default' => false, 'is_featured' => false,
                'prices' => ['month' => ['price' => 49, 'active' => true], 'half_year' => ['price' => 259, 'active' => false], 'year' => ['price' => 469, 'active' => true]],
                'features' => ['languages' => null, 'tasks' => null, 'extension' => null, 'ai_basic' => 300, 'ai_writing' => 100, 'ai_review' => 100, 'chat_assistant' => 100, 'community_post' => null, 'community_pictures' => null, 'profile_comments' => null, 'priority_support' => null, 'export' => null],
            ],
        ];

        $order = 0;
        foreach ($plans as $code => $definition) {
            $plan = Plan::query()->firstOrCreate(['code' => $code], [
                ...collect($definition)->except('features')->all(),
                'currency' => $currency,
                'is_public' => true,
                'on_sale' => true,
                'sort_order' => ++$order,
            ]);
            if ($plan->wasRecentlyCreated) {
                $features = Feature::query()->whereIn('code', array_keys($definition['features']))->pluck('id', 'code');
                $plan->features()->sync(collect($definition['features'])->mapWithKeys(fn (?int $allowance, string $code) => [$features[$code] => ['allowance' => $allowance]])->all());
            }
        }
    }

    /** Three packs of extra uses for every feature that can have them, cheaper per use in bulk. */
    private function usagePacks(): void
    {
        if (UsagePack::query()->exists()) {
            return;
        }

        $currency = (string) config('saas.currency', 'SAR');
        $prices = Feature::query()->whereIn('code', FeatureCatalog::packable())->pluck('extra_use_price', 'code');
        foreach (FeatureCatalog::packable() as $code) {
            $unit = (float) ($prices[$code] ?? 0);
            if ($unit <= 0) {
                continue;
            }
            foreach ([[10, 0], [50, 10], [200, 20]] as $index => [$amount, $discount]) {
                UsagePack::query()->create([
                    'feature_code' => $code, 'amount' => $amount, 'discount_percent' => $discount,
                    'price' => round($amount * $unit * (100 - $discount) / 100, 2), 'currency' => $currency,
                    'is_active' => true, 'sort_order' => $index + 1,
                ]);
            }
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

        foreach ([
            ['announcements', ['en' => 'Announcements', 'ar' => 'الإعلانات'], ['en' => 'News from the team.', 'ar' => 'أخبار من الفريق.'], 'megaphone', 'roles', ['owner']],
            ['general', ['en' => 'General', 'ar' => 'عام'], ['en' => 'Introduce yourself and talk about anything related.', 'ar' => 'عرّف بنفسك وتحدّث عن أي شيء ذي صلة.'], 'messages-square', 'members', null],
            ['help', ['en' => 'Help', 'ar' => 'المساعدة'], ['en' => 'Questions about using the product.', 'ar' => 'أسئلة عن استخدام المنتج.'], 'life-buoy', 'members', null],
            ['feedback', ['en' => 'Feedback', 'ar' => 'الملاحظات'], ['en' => 'Ideas, requests and what could be better.', 'ar' => 'أفكار وطلبات وما يمكن تحسينه.'], 'lightbulb', 'members', null],
            ['show-and-tell', ['en' => 'Show and tell', 'ar' => 'اعرض تجربتك'], ['en' => 'Share what you built or learned.', 'ar' => 'شارك ما بنيته أو تعلّمته.'], 'sparkles', 'members', null],
        ] as $index => [$slug, $title, $description, $icon, $postAccess, $postRoles]) {
            ForumCategory::query()->firstOrCreate(['slug' => $slug], [
                'title' => $title, 'description' => $description, 'icon' => $icon, 'sort_order' => $index + 1,
                'view_access' => 'public', 'post_access' => $postAccess, 'post_roles' => $postRoles,
            ]);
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

    /** Why someone removed the Chrome extension (the survey Chrome opens). */
    private function removalReasons(): void
    {
        foreach ([
            'not_working' => ['en' => 'It did not work as expected', 'ar' => 'لم تعمل كما توقعت'],
            'hard_to_use' => ['en' => 'It was hard to use', 'ar' => 'كان استخدامها صعبًا'],
            'privacy' => ['en' => 'I was worried about my privacy', 'ar' => 'كنت قلقًا على خصوصيتي'],
            'too_many_alerts' => ['en' => 'Too many alerts', 'ar' => 'تنبيهات كثيرة'],
            'not_needed' => ['en' => 'I do not need it any more', 'ar' => 'لم أعد أحتاجها'],
            'other' => ['en' => 'Another reason', 'ar' => 'سبب آخر'],
        ] as $key => $label) {
            ExtensionRemovalReason::withTrashed()->firstOrCreate(['key' => $key], ['label' => $label, 'sort_order' => count(ExtensionRemovalReason::withTrashed()->get())]);
        }
    }

    /** Who receives each staff alert until staff change it (Admin -> Staff alerts). */
    private function staffAlerts(): void
    {
        $alerts = [
            'staff_support_message' => [['owner', 'support'], true], 'staff_forum_report' => [['owner', 'support'], true],
            'staff_new_member' => [['owner', 'support'], false], 'staff_new_subscription' => [['owner', 'billing'], true],
            'staff_partner_application' => [['owner', 'billing'], true], 'staff_partner_payout_request' => [['owner', 'billing'], true],
            'staff_payment_receipt' => [['owner', 'billing', 'store_manager'], true], 'staff_cancellation_request' => [['owner', 'billing'], true],
            'staff_new_thread' => [['owner', 'support'], false], 'staff_blog_comment' => [['owner', 'content_editor'], true],
            'staff_extension_connected' => [['owner', 'support'], false], 'staff_email_failed' => [['owner'], false],
            'staff_health_failing' => [['owner'], true], 'staff_new_review' => [['owner', 'content_editor'], true],
            'staff_chat_message' => [['owner', 'support'], false], 'staff_knowledge_review' => [['owner', 'content_editor'], false],
            'staff_telegram_answered' => [['owner', 'support'], false], 'staff_telegram_unanswered' => [['owner', 'support'], false],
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
