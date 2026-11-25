<?php

namespace App\Support;

use Locale;

/**
 * Every country and territory (ISO 3166-1 alpha-2) with its name in a language and its
 * flag, for the country pickers on server-rendered pages (the Vue app has the same list
 * in resources/app/src/composables/countries.ts).
 */
class Countries
{
    public const CODES = [
        'AD', 'AE', 'AF', 'AG', 'AI', 'AL', 'AM', 'AO', 'AQ', 'AR', 'AS', 'AT', 'AU', 'AW', 'AX', 'AZ',
        'BA', 'BB', 'BD', 'BE', 'BF', 'BG', 'BH', 'BI', 'BJ', 'BL', 'BM', 'BN', 'BO', 'BQ', 'BR', 'BS', 'BT', 'BV', 'BW', 'BY', 'BZ',
        'CA', 'CC', 'CD', 'CF', 'CG', 'CH', 'CI', 'CK', 'CL', 'CM', 'CN', 'CO', 'CR', 'CU', 'CV', 'CW', 'CX', 'CY', 'CZ',
        'DE', 'DJ', 'DK', 'DM', 'DO', 'DZ', 'EC', 'EE', 'EG', 'EH', 'ER', 'ES', 'ET',
        'FI', 'FJ', 'FK', 'FM', 'FO', 'FR', 'GA', 'GB', 'GD', 'GE', 'GF', 'GG', 'GH', 'GI', 'GL', 'GM', 'GN', 'GP', 'GQ', 'GR', 'GS', 'GT', 'GU', 'GW', 'GY',
        'HK', 'HM', 'HN', 'HR', 'HT', 'HU', 'ID', 'IE', 'IL', 'IM', 'IN', 'IO', 'IQ', 'IR', 'IS', 'IT', 'JE', 'JM', 'JO', 'JP',
        'KE', 'KG', 'KH', 'KI', 'KM', 'KN', 'KP', 'KR', 'KW', 'KY', 'KZ', 'LA', 'LB', 'LC', 'LI', 'LK', 'LR', 'LS', 'LT', 'LU', 'LV', 'LY',
        'MA', 'MC', 'MD', 'ME', 'MF', 'MG', 'MH', 'MK', 'ML', 'MM', 'MN', 'MO', 'MP', 'MQ', 'MR', 'MS', 'MT', 'MU', 'MV', 'MW', 'MX', 'MY', 'MZ',
        'NA', 'NC', 'NE', 'NF', 'NG', 'NI', 'NL', 'NO', 'NP', 'NR', 'NU', 'NZ', 'OM',
        'PA', 'PE', 'PF', 'PG', 'PH', 'PK', 'PL', 'PM', 'PN', 'PR', 'PS', 'PT', 'PW', 'PY', 'QA', 'RE', 'RO', 'RS', 'RU', 'RW',
        'SA', 'SB', 'SC', 'SD', 'SE', 'SG', 'SH', 'SI', 'SJ', 'SK', 'SL', 'SM', 'SN', 'SO', 'SR', 'SS', 'ST', 'SV', 'SX', 'SY', 'SZ',
        'TC', 'TD', 'TF', 'TG', 'TH', 'TJ', 'TK', 'TL', 'TM', 'TN', 'TO', 'TR', 'TT', 'TV', 'TW', 'TZ',
        'UA', 'UG', 'UM', 'US', 'UY', 'UZ', 'VA', 'VC', 'VE', 'VG', 'VI', 'VN', 'VU', 'WF', 'WS', 'YE', 'YT', 'ZA', 'ZM', 'ZW',
    ];

    /** Shown first: the countries most members come from. */
    public const COMMON = ['SA', 'GB', 'US', 'CA', 'AU', 'IE', 'NZ', 'DE', 'FR', 'NL', 'MY', 'JP', 'KR', 'CN'];

    public static function name(string $code, ?string $locale = null): string
    {
        return Locale::getDisplayRegion('-'.$code, $locale ?? app()->getLocale()) ?: $code;
    }

    /** The flag emoji ("SA" → 🇸🇦). */
    public static function flag(?string $code): string
    {
        if (! $code || ! preg_match('/^[A-Za-z]{2}$/', $code)) {
            return '';
        }

        return implode('', array_map(fn (string $letter) => mb_chr(0x1F1E6 + ord($letter) - 65), str_split(strtoupper($code))));
    }

    /**
     * Every country for a picker: the common ones first, then the rest by name, each with
     * words to search by in both languages.
     *
     * @return list<array{code: string, name: string, flag: string, search: string}>
     */
    public static function options(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $other = $locale === 'ar' ? 'en' : 'ar';
        $all = collect(self::CODES)->map(fn (string $code) => [
            'code' => $code,
            'name' => self::name($code, $locale),
            'flag' => self::flag($code),
            'search' => mb_strtolower(self::name($code, $locale).' '.self::name($code, $other).' '.$code),
        ])->sortBy('name', SORT_LOCALE_STRING)->values();

        return $all->filter(fn (array $country) => in_array($country['code'], self::COMMON, true))
            ->sortBy(fn (array $country) => array_search($country['code'], self::COMMON, true))
            ->concat($all->reject(fn (array $country) => in_array($country['code'], self::COMMON, true)))
            ->values()->all();
    }
}
