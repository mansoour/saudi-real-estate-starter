<?php

namespace App\Billing;

use NumberFormatter;

/**
 * Amounts of money as people read them, in the current language: the number first, then
 * the currency ("49 ⃁" in both languages), without decimals for whole amounts.
 *
 * The Saudi riyal sign (U+20C1) is drawn by the one-glyph "Saudi Riyal" web font in
 * public/fonts/fonts.css. Plain-text channels (emails, chat bots, SMS) cannot rely on that
 * font, so they use text() instead, which spells the currency out.
 */
final class Money
{
    public const RIYAL_SIGN = "\u{20C1}";

    /** The amount for web pages and the app: "2,000 ⃁". */
    public static function amount(float $amount, string $currency): string
    {
        return self::number($amount)."\u{00A0}".self::symbol($currency);
    }

    /** The sign a web page shows for $currency: the riyal sign for SAR, else the code. */
    public static function symbol(string $currency): string
    {
        return strtoupper($currency) === 'SAR' ? self::RIYAL_SIGN : strtoupper($currency);
    }

    /** The amount for plain text: "2,000 SAR" or "2,000 ر.س". */
    public static function text(float $amount, string $currency): string
    {
        $code = strtoupper($currency);
        $label = $code === 'SAR' && str_starts_with(app()->getLocale(), 'ar') ? 'ر.س' : $code;

        return self::number($amount)."\u{00A0}".$label;
    }

    private static function number(float $amount): string
    {
        $formatter = new NumberFormatter(app()->getLocale(), NumberFormatter::DECIMAL);
        $digits = floor($amount) === $amount ? 0 : 2;
        $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $digits);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $digits);

        return (string) $formatter->format($amount);
    }
}
