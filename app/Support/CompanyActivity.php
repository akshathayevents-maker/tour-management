<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Models\Activity;

/**
 * Everything done in one company, by its team or by its customers on their
 * links. activity_log has no company_id, so it is read from who did it.
 */
class CompanyActivity
{
    public static function query(?int $companyId): Builder
    {
        return Activity::query()->where(function (Builder $query) use ($companyId) {
            foreach ([User::query(), Customer::query()->withTrashed()] as $people) {
                $query->orWhere(fn (Builder $query) => $query
                    ->where('causer_type', $people->getModel()->getMorphClass())
                    ->whereIn('causer_id', $people->where('company_id', $companyId)->select('id')));
            }
        });
    }
}
