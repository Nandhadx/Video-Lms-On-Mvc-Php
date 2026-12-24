<?php
declare(strict_types=1);
namespace App\Services;

/** Video timestamps are stored as integer seconds; people type "90", "1:30" or "1:02:03". */
final class TimeFormat
{
    public static function parse(string $s): ?int
    {
        $s = trim($s);
        if ($s === '') { return null; }
        if (ctype_digit($s)) { return (int)$s; }
        if (!preg_match('/^(?:(\d{1,2}):)?(\d{1,3}):([0-5]?\d)$/', $s, $m)) { return null; }
        $h = $m[1] === '' ? 0 : (int)$m[1];
        $min = (int)$m[2];
        if ($m[1] !== '' && $min > 59) { return null; }
        return $h * 3600 + $min * 60 + (int)$m[3];
    }

    public static function format(int $sec): string
    {
        $h = intdiv($sec, 3600); $m = intdiv($sec % 3600, 60); $s = $sec % 60;
        return $h > 0 ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%d:%02d', $m, $s);
    }
}
