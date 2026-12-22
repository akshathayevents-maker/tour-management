<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** The month a report is for, from ?month=2026-12. */
class Month
{
    /** The asked-for month, or this month when missing or malformed. */
    public static function fromRequest(Request $request): CarbonImmutable
    {
        $value = $request->query('month');

        if (is_string($value) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $m) && (int) $m[1] >= 2000 && (int) $m[1] <= 2100) {
            return CarbonImmutable::create((int) $m[1], (int) $m[2], 1)->startOfMonth();
        }

        return CarbonImmutable::now()->startOfMonth();
    }

    /** Text that a spreadsheet would run as a formula is quoted; numbers stay numbers. */
    public static function csvCell(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
