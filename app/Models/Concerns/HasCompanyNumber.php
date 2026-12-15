<?php

namespace App\Models\Concerns;

use App\Support\CompanyCounter;

/**
 * The number people read and say, like "Booking #12". Each company counts its
 * own. Use after BelongsToCompany, which fills in the company first.
 */
trait HasCompanyNumber
{
    protected static function bootHasCompanyNumber(): void
    {
        static::creating(function ($model) {
            $model->number = CompanyCounter::next($model->company_id, $model->getTable());
        });
    }
}
