<?php

namespace App\Billing;

use NumberFormatter;

/**
 * Amounts of money as people read them, in the current language: "SAR 49" or "49 ر.س.",
 * without decimals for whole amounts.
 */
final class Money
{
    public static function amount(float $amount, string $currency): string
    {
        $formatter = new NumberFormatter(app()->getLocale(), NumberFormatter::CURRENCY);

        // Whole amounts without decimals ("SAR 49", not "SAR 49.00").
        if (floor($amount) === $amount) {
            $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, 0);
        }

        return (string) $formatter->formatCurrency($amount, $currency);
    }
}
