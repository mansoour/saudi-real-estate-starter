<?php

namespace App\Support;

/**
 * A cell for a CSV file staff open in a spreadsheet app: text a member typed that starts like a
 * formula (= + - @ tab, carriage return) gets a leading quote, so it shows as text and never runs.
 */
final class CsvCell
{
    public static function safe(?string $value): ?string
    {
        return $value !== null && ! is_numeric($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
