<?php

namespace Database\Seeders;

use App\Models\PaymentAccount;
use App\Models\Testimonial;
use Illuminate\Database\Seeder;

/**
 * Teezaar's own data: the payment accounts for paying requests by transfer (the Al Rajhi bank
 * account and the e-wallets on the office's mobile number) and the office's client reviews. Run
 * once at deployment (`php artisan db:seed --class=OfficeSeeder --force`); accounts are added only
 * while there are none, and a review only once. Staff change them later in Admin, Billing, Payment
 * accounts and Admin, Reviews.
 */
class OfficeSeeder extends Seeder
{
    private const ACCOUNT_NAME = 'منصور مبارك الشهراني';

    private const WALLET_PHONE = '0509492070';

    /** Wallets the office receives on, in the order shown. */
    private const WALLETS = ['stcpay', 'urpay', 'alinmapay', 'barq', 'mobilypay', 'tiqmo', 'friendipay'];

    /** The office's client reviews: [name, where and what in Arabic and English, review in Arabic and English]. */
    private const REVIEWS = [
        ['عبدالله العتيبي', 'الرياض | شراء فيلا', 'Riyadh | Bought a villa',
            'كنت أبحث عن فيلا تناسب عائلتي وميزانيتي، وفريق تيزار اختصر عليّ الكثير من الوقت والجهد. تعامل راقٍ ووضوح في كل التفاصيل حتى استلام المفاتيح.',
            'I was looking for a villa that suits my family and my budget, and the Teezaar team saved me a lot of time and effort. Professional service and clarity in every detail, right up to receiving the keys.'],
        ['نورة القحطاني', 'جدة | استئجار شقة', 'Jeddah | Rented an apartment',
            'أكثر شيء أعجبني سهولة البحث ودقة المعلومات والصور. لقيت الشقة المناسبة خلال أيام، وكانت التجربة من البداية للنهاية مريحة وسلسة.',
            'What I liked most was how easy the search was and how accurate the information and photos were. I found the right apartment within days, and the experience was comfortable and smooth from start to finish.'],
        ['خالد الدوسري', 'الخبر | بيع عقار', 'Khobar | Sold a property',
            'عرضت عقاري عن طريق تيزار، وأعجبني احترافهم في التصوير والتسويق والتواصل مع المشترين. تمت البيعة بسعر مرضٍ وخلال فترة أقصر مما توقعت.',
            'I listed my property through Teezaar and was impressed by how professional they were with the photography, the marketing and dealing with buyers. The sale closed at a good price and sooner than I expected.'],
        ['سارة الشهراني', 'أبها | شراء أرض', 'Abha | Bought land',
            'كانت أول تجربة لي في شراء أرض، وكان عندي الكثير من التساؤلات. الفريق شرح لي كل خطوة بكل صبر واهتمام، وساعدني أختار الموقع المناسب بثقة.',
            'It was my first time buying land and I had a lot of questions. The team explained every step patiently and carefully, and helped me choose the right location with confidence.'],
    ];

    public function run(): void
    {
        $this->accounts();
        $this->reviews();
    }

    private function reviews(): void
    {
        foreach (self::REVIEWS as $index => [$name, $titleAr, $titleEn, $quoteAr, $quoteEn]) {
            if (Testimonial::query()->where('author_name', $name)->exists()) {
                continue;
            }
            Testimonial::query()->create([
                'status' => 'approved', 'author_name' => $name, 'show_name' => true,
                'author_title' => ['ar' => $titleAr, 'en' => $titleEn], 'quote' => ['ar' => $quoteAr, 'en' => $quoteEn],
                'rating' => 5, 'consent_confirmed' => true, 'is_published' => true, 'on_home' => true, 'sort_order' => $index + 1,
                'locale' => null, 'reviewed_at' => now(),
            ]);
        }
    }

    private function accounts(): void
    {
        if (PaymentAccount::query()->exists()) {
            $this->command?->info('Payment accounts already exist; none added.');

            return;
        }

        PaymentAccount::query()->create([
            'kind' => 'bank', 'provider' => 'alrajhi', 'account_name' => self::ACCOUNT_NAME,
            'iban' => 'SA3180000490608010070347', 'account_number' => '490608010070347', 'is_active' => true, 'sort_order' => 1,
        ]);
        foreach (self::WALLETS as $index => $wallet) {
            PaymentAccount::query()->create([
                'kind' => 'wallet', 'provider' => $wallet, 'account_name' => self::ACCOUNT_NAME,
                'phone' => self::WALLET_PHONE, 'is_active' => true, 'sort_order' => $index + 2,
            ]);
        }
        $this->command?->info('Added the office bank account and '.count(self::WALLETS).' e-wallets.');
    }
}
