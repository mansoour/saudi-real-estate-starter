<?php

namespace App\Services\Community;

/**
 * Starter guide threads the team posts in the community (saas:seed-community-guides), in the
 * site's main language: a welcome with the house rules, and how to report a problem. Edit
 * them here before seeding, or afterwards in the community itself.
 */
final class CommunityGuides
{
    /**
     * @return list<array{category: string, title: string, body: string, pinned?: bool, prefix?: string}>
     */
    public static function all(string $locale): array
    {
        return $locale === 'ar' ? self::arabic() : self::english();
    }

    /**
     * @return list<array{category: string, title: string, body: string, pinned?: bool, prefix?: string}>
     */
    private static function english(): array
    {
        return [
            [
                'category' => 'general',
                'pinned' => true,
                'title' => 'Welcome to the community: read this before your first post',
                'body' => <<<'MD'
Welcome! This is the place to ask questions, share what works for you and help other members.

**Where to post**

- **Questions about using the product:** *Help*.
- **Ideas and requests:** *Feedback*.
- **Something you built or learned:** *Show and tell*.

**Before you post**

1. **Search first.** Someone may already have asked the same question.
2. **Write a clear title** that says what you need at a glance.
3. **Give the details** others need to help: what you tried and what happened.

**House rules**

- Be kind and stay on topic.
- Never post passwords, payment details or other private information.
- Mark the reply that solved your question as the answer, so the next person finds it.
MD,
            ],
            [
                'category' => 'help',
                'title' => 'How to report a problem so we can fix it quickly',
                'body' => <<<'MD'
Found something that does not work? A good report helps us fix it fast. Please include:

1. **What you did**, step by step.
2. **What you expected** to happen.
3. **What happened instead**, with the exact message if there was one.
4. **Where**: the page address, your browser and device.

A screenshot helps a lot. For anything about your account or a payment, contact support from the contact page instead, so your details stay private.
MD,
            ],
        ];
    }

    /**
     * @return list<array{category: string, title: string, body: string, pinned?: bool, prefix?: string}>
     */
    private static function arabic(): array
    {
        return [
            [
                'category' => 'general',
                'pinned' => true,
                'title' => 'أهلًا بك في المجتمع: اقرأ هذا قبل أول مشاركة',
                'body' => <<<'MD'
أهلًا بك! هذا المكان لطرح الأسئلة ومشاركة ما ينجح معك ومساعدة الأعضاء الآخرين.

**أين تنشر موضوعك؟**

- **أسئلة عن استخدام المنتج:** قسم *المساعدة*.
- **أفكار وطلبات:** قسم *الملاحظات*.
- **شيء بنيته أو تعلّمته:** قسم *اعرض تجربتك*.

**قبل أن تنشر**

1. **ابحث أولًا،** فربما سأل أحدهم السؤال نفسه.
2. **اكتب عنوانًا واضحًا** يوضح ما تحتاجه من النظرة الأولى.
3. **أضف التفاصيل** التي يحتاجها الآخرون لمساعدتك: ما الذي جربته وما الذي حدث.

**قواعد المجتمع**

- كن لطيفًا والتزم بموضوع النقاش.
- لا تنشر كلمات المرور أو بيانات الدفع أو أي معلومات خاصة.
- اختر الرد الذي حلّ سؤالك كإجابة، ليجده من يأتي بعدك.
MD,
            ],
            [
                'category' => 'help',
                'title' => 'كيف تبلّغ عن مشكلة لنصلحها بسرعة',
                'body' => <<<'MD'
وجدت شيئًا لا يعمل؟ البلاغ الواضح يساعدنا على إصلاحه بسرعة. اذكر فيه:

1. **ما الذي فعلته** خطوة بخطوة.
2. **ما الذي توقعت** أن يحدث.
3. **ما الذي حدث فعلًا،** مع نص الرسالة إن ظهرت.
4. **أين:** عنوان الصفحة والمتصفح والجهاز.

الصورة تساعد كثيرًا. وفي ما يخص حسابك أو الدفع، تواصل مع الدعم من صفحة التواصل حتى تبقى بياناتك خاصة.
MD,
            ],
        ];
    }
}
