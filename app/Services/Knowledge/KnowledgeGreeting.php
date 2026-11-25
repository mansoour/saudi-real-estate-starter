<?php

namespace App\Services\Knowledge;

use App\Branding\Branding;

/**
 * A message that is only a greeting, thanks, goodbye or acknowledgement ("ok", "تمام", an emoji
 * alone) (ADR-016), in Arabic (any dialect,
 * with or without diacritics) or English: answered on every channel with the right reply
 * ("وعليكم السلام" to a salam), with no AI call and nothing counted. A greeting followed by a
 * question is a question: the AI answers it, returning the salam first.
 */
class KnowledgeGreeting
{
    /** Kinds, strongest first: a salam is returned even when thanks come with it. */
    private const PHRASES = [
        'salam' => [
            'السلام عليكم ورحمه الله وبركاته', 'السلام عليكم ورحمه الله', 'السلام عليكم', 'سلام عليكم', 'السلام', 'سلام',
            'assalamu alaikum', 'assalamualaikum', 'asalamualaikum', 'assalam alaikum', 'salam alaikum', 'salamu alaikum', 'salaam', 'salam',
        ],
        'thanks' => [
            'الله يعطيك العافيه', 'يعطيك العافيه', 'جزاك الله خيرا', 'جزاك الله خير', 'شكرا جزيلا', 'شكرا لك', 'شكرا لكم', 'شكرا', 'مشكور', 'مشكورين', 'تسلم', 'ما قصرت', 'ماقصرت',
            'thank you so much', 'thank you', 'thanks a lot', 'thanks', 'thx', 'ty',
        ],
        'bye' => [
            'مع السلامه', 'في امان الله', 'الله يحفظك', 'باي',
            'goodbye', 'good bye', 'bye', 'see you',
        ],
        'hello' => [
            'صباح الخير', 'صباح النور', 'مساء الخير', 'مساء النور', 'مرحبا بك', 'مرحبتين', 'مرحبا', 'اهلا وسهلا', 'اهلين', 'اهلا', 'هلا والله', 'هلا وغلا', 'هلا', 'هاي', 'هلو',
            'good morning', 'good evening', 'good afternoon', 'hello', 'hey there', 'hey', 'hi there', 'hi', 'hola',
        ],
        'ack' => [
            'تمام التمام', 'تمام', 'طيب', 'اوكي', 'اوك', 'حسنا', 'زين', 'فهمت', 'واضح', 'ممتاز', 'رائع', 'جميل', 'حلو', 'ابشر', 'تم', 'نعم', 'ايوه', 'ايه', 'اي', 'لا',
            'okay', 'okey', 'ok', 'k', 'got it', 'alright', 'all right', 'great', 'perfect', 'cool', 'nice', 'sure', 'yes', 'yep', 'no', 'nope',
        ],
    ];

    /** Words that may come with a greeting without making it a question. */
    private const FILLER = [
        'كيف الحال', 'كيف حالك', 'كيف حالكم', 'كيفك', 'كيفكم', 'شلونك', 'شلونكم', 'اخبارك', 'اخباركم', 'عساك بخير', 'عساكم بخير',
        'how are you', 'how r u',
        'ورحمه الله', 'وبركاته', 'جميعا', 'يا', 'فريق', 'الفريق', 'team', 'everyone', 'all', 'وعليكم', 'عليكم', 'والله', 'الله', 'لك', 'لكم', 'و', 'and', 'very', 'much', 'so',
    ];

    /** The kind of greeting (salam, hello, thanks, bye, ack), or null when the message asks something. */
    public function detect(string $message): ?string
    {
        $text = ' '.self::normalize($message).' ';
        // Only emojis or punctuation ("👍", "🙏", "!!"): taken as an acknowledgement.
        if (trim($text) === '') {
            return trim($message) === '' ? null : 'ack';
        }
        if (mb_strlen($text) > 80) {
            return null;
        }

        $kind = null;
        foreach (self::PHRASES as $type => $phrases) {
            foreach ($phrases as $phrase) {
                $phrase = ' '.self::normalize($phrase).' ';
                if (str_contains($text, $phrase)) {
                    $kind ??= $type;
                    $text = str_replace($phrase, ' ', $text);
                }
            }
        }
        if ($kind === null) {
            return null;
        }
        // The site's own name ("hello {name}") is a filler too.
        $names = array_filter([...array_values(config('saas.name', [])), ...array_values(array_filter((array) (app(Branding::class)->all()['name'] ?? [])))]);
        foreach ([...self::FILLER, ...$names] as $filler) {
            $text = str_replace(' '.self::normalize((string) $filler).' ', ' ', $text);
        }

        return trim($text) === '' ? $kind : null;
    }

    /** Lower case, no diacritics or tatweel, one spelling of alef, ya and ta marbuta, letters and digits only. */
    public static function normalize(string $text): string
    {
        $text = mb_strtolower(preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $text) ?? '');
        $text = strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ی' => 'ي', 'ة' => 'ه', 'ک' => 'ك']);
        // Repeated letters ("هلااا", "hiii") count once.
        $text = preg_replace('/(\p{L})\1{2,}/u', '$1', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text) ?? '') ?? '');
    }
}
