<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Hands out 1, 2, 3 … per company and kind of record, never the same number twice. */
class CompanyCounter
{
    public static function next(int $companyId, string $kind): int
    {
        return DB::transaction(function () use ($companyId, $kind) {
            $counter = ['company_id' => $companyId, 'kind' => $kind];

            DB::table('company_counters')->insertOrIgnore([...$counter, 'last_number' => 0]);

            // The update holds the row, so two people saving together wait for each other.
            DB::table('company_counters')->where($counter)->increment('last_number');

            return (int) DB::table('company_counters')->where($counter)->value('last_number');
        });
    }
}
