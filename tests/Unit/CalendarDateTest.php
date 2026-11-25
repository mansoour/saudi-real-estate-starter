<?php

namespace Tests\Unit;

use App\Support\CalendarDate;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CalendarDateTest extends TestCase
{
    /**
     * Umm al-Qura month starts as observed in Saudi Arabia.
     *
     * @return array<string, array{string, string}>
     */
    public static function knownHijriDates(): array
    {
        return [
            '1 Ramadan 1445' => ['1445-09-01', '2024-03-11'],
            '1 Muharram 1446' => ['1446-01-01', '2024-07-07'],
            '1 Muharram 1447' => ['1447-01-01', '2025-06-26'],
        ];
    }

    #[DataProvider('knownHijriDates')]
    public function test_hijri_dates_convert_to_the_gregorian_day(string $hijri, string $gregorian): void
    {
        $this->assertSame($gregorian, CalendarDate::toGregorian($hijri, CalendarDate::HIJRI));
    }

    public function test_gregorian_dates_pass_through_when_real(): void
    {
        $this->assertSame('2024-02-29', CalendarDate::toGregorian('2024-02-29', CalendarDate::GREGORIAN));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function impossibleDates(): array
    {
        return [
            'Gregorian 30 Feb' => ['2025-02-30', CalendarDate::GREGORIAN],
            'Hijri 30th of a 29-day month' => ['1446-01-30', CalendarDate::HIJRI],
            'Hijri month 13' => ['1446-13-01', CalendarDate::HIJRI],
            'bad format' => ['1446/01/01', CalendarDate::HIJRI],
            'unknown calendar' => ['2025-01-01', 'julian'],
        ];
    }

    #[DataProvider('impossibleDates')]
    public function test_impossible_dates_are_rejected(string $input, string $calendar): void
    {
        $this->expectException(InvalidArgumentException::class);

        CalendarDate::toGregorian($input, $calendar);
    }
}
