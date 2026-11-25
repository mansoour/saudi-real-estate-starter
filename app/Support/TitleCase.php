<?php

namespace App\Support;

class TitleCase
{
    private const ACRONYMS = ['AI', 'API', 'CSS', 'HTML', 'IELTS', 'TOEFL', 'GMAT', 'GRE', 'SAT', 'GPA', 'STEM', 'UCAS', 'MBA', 'USA', 'UAE', 'UK', 'EU', 'NYU', 'UBC', 'UCL', 'MIT', 'MSU', 'IBM', 'SSO', 'SAML'];

    /** Short joining words stay lowercase inside a title ("Tips for the First Week of a Project"). */
    private const MINOR_WORDS = ['a', 'an', 'the', 'and', 'but', 'or', 'nor', 'for', 'so', 'yet', 'as', 'at', 'by', 'in', 'of', 'off', 'on', 'per', 'to', 'up', 'via', 'vs', 'with', 'from', 'into', 'onto', 'over'];

    /**
     * Capitalize words while preserving acronyms, brand casing and apostrophes. Minor words
     * stay lowercase unless they open the title or follow a colon.
     */
    public static function english(string $title): string
    {
        return preg_replace_callback('/(?<![\p{L}\p{N}\x{2019}\x{0027}])[\p{L}][\p{L}\p{N}\x{2019}\x{0027}]*/u', function (array $match) use ($title): string {
            [$word, $offset] = $match[0];
            if (in_array(mb_strtoupper($word), self::ACRONYMS, true) && mb_strlen($word) > 2) {
                return mb_strtoupper($word);
            }
            if (preg_match('/^[\p{Lu}\p{N}]+$/u', $word) && ! in_array($word, self::ACRONYMS, true)) {
                $word = mb_strtolower($word);
            }
            if (preg_match('/\p{Lu}/u', mb_substr($word, 1))) {
                return $word;
            }

            $opensTitle = trim(substr($title, 0, $offset)) === '' || preg_match('/:\s*$/u', substr($title, 0, $offset)) === 1;
            if (! $opensTitle && in_array(mb_strtolower($word), self::MINOR_WORDS, true)) {
                return mb_strtolower($word);
            }

            return mb_strtoupper(mb_substr($word, 0, 1)).mb_substr($word, 1);
        }, $title, flags: PREG_OFFSET_CAPTURE) ?? $title;
    }
}
