<?php

return [
    'statuses' => [
        'pending' => 'بانتظار الدفع',
        'review' => 'الإيصال قيد المراجعة',
        'paid' => 'مدفوع',
        'failed' => 'لم يكتمل',
        'cancelled' => 'ملغى',
        'expired' => 'أُلغي تلقائيًا',
        'refunded' => 'مسترد',
    ],
    'methods' => [
        'mada' => 'مدى',
        'visa' => 'فيزا',
        'master' => 'ماستركارد',
        'amex' => 'أمريكان إكسبريس',
        'apple_pay' => 'Apple Pay',
        'stc_pay' => 'STC Pay',
        'bank_transfer' => 'تحويل بنكي',
        'wallet' => 'تحويل من محفظة',
    ],
    'pay_methods' => [
        'bank_transfer' => 'تحويل بنكي',
        'wallet_transfer' => 'تحويل محفظة إلكترونية',
        'mada' => 'مدى',
        'visa' => 'فيزا',
        'mastercard' => 'ماستركارد',
        'apple_pay' => 'Apple Pay',
        'samsung_pay' => 'Samsung Pay',
        'google_pay' => 'Google Pay',
        'amex' => 'أمريكان إكسبريس',
        'maestro' => 'مايسترو',
        'tabby' => 'تابي',
        'tamara' => 'تمارا',
    ],
    'providers' => [
        'tuwaiqpay' => 'طويق باي',
        'paymob' => 'Paymob',
        'tabby' => 'تابي',
        'tamara' => 'تمارا',
    ],
    'errors' => [
        'unavailable' => 'الدفع الإلكتروني غير متاح الآن. تواصل معنا من فضلك.',
        'currency' => 'لا يمكن الدفع بهذه العملة إلكترونيًا. تواصل معنا من فضلك.',
        'provider' => 'تعذّر على مزوّد الدفع إنشاء فاتورتك. حاول مجددًا بعد دقائق.',
        'mobile' => 'أدخل رقم جوال صحيحًا مثل 05XXXXXXXX، أو رقمًا دوليًا يبدأ بـ +.',
    ],
];
