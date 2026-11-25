<?php

namespace App\Support;

use IntlCalendar;
use InvalidArgumentException;

/**
 * Dates entered in the Gregorian or Hijri (Umm al-Qura) calendar, normalized to a
 * Gregorian date while keeping what the member actually typed.
 */
final class CalendarDate
{
    public const GREGORIAN = 'gregorian';

    public const HIJRI = 'hijri';

    public const CALENDARS = [self::GREGORIAN, self::HIJRI];

    /**
     * @param  string  $input  YYYY-MM-DD in the given calendar
     * @return string Gregorian YYYY-MM-DD
     */
    public static function toGregorian(string $input, string $calendar): string
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $input, $m)) {
            throw new InvalidArgumentException('Expected YYYY-MM-DD.');
        }

        [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];

        if ($calendar === self::GREGORIAN) {
            if (! checkdate($month, $day, $year)) {
                throw new InvalidArgumentException('Not a real Gregorian date.');
            }

            return sprintf('%04d-%02d-%02d', $year, $month, $day);
        }

        if ($calendar !== self::HIJRI || $month < 1 || $month > 12 || $day < 1 || $day > 30 || $year < 1300 || $year > 1600) {
            throw new InvalidArgumentException('Not a supported Hijri date.');
        }

        $hijri = IntlCalendar::createInstance('UTC', '@calendar=islamic-umalqura');
        $hijri->clear();
        $hijri->setLenient(false);
        $hijri->set($year, $month - 1, $day);
        $timestamp = $hijri->getTime();

        // Non-lenient ICU flags impossible days (e.g. 30th of a 29-day month).
        if ($timestamp === false || intl_get_error_code() !== 0) {
            throw new InvalidArgumentException('Not a real Hijri date.');
        }

        return gmdate('Y-m-d', (int) floor($timestamp / 1000));
    }
}
