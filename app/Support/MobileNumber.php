<?php

namespace App\Support;

/**
 * Mobile numbers as people type them and as they are kept: Saudi numbers may be typed as
 * 05XXXXXXXX, 5XXXXXXXX or 9665XXXXXXXX and are kept as +9665XXXXXXXX; other countries need their
 * + code.
 */
final class MobileNumber
{
    /** The number as it is kept (+966…), or null when it is not a mobile number. */
    public static function normalize(string $mobile): ?string
    {
        $digits = preg_replace('/[^\d+]/', '', $mobile) ?? '';
        $digits = preg_replace('/^00/', '+', $digits) ?? $digits;

        return match (true) {
            preg_match('/^\+9665\d{8}$/', $digits) === 1 => $digits,
            preg_match('/^9665\d{8}$/', $digits) === 1 => '+'.$digits,
            preg_match('/^05\d{8}$/', $digits) === 1 => '+966'.substr($digits, 1),
            preg_match('/^5\d{8}$/', $digits) === 1 => '+966'.$digits,
            preg_match('/^\+[1-9]\d{7,14}$/', $digits) === 1 => $digits,
            default => null,
        };
    }

    /** A kept Saudi number as people write it (05XXXXXXXX); other numbers as they are. */
    public static function local(string $mobile): string
    {
        return preg_match('/^\+9665\d{8}$/', $mobile) === 1 ? '0'.substr($mobile, 4) : $mobile;
    }
}
