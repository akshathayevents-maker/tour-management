<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

class ActivityLogController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        $companyUserIds = User::query()->where('company_id', $user->company_id)->pluck('id');

        $activity = Activity::query()
            ->where('causer_type', User::class)
            ->whereIn('causer_id', $companyUserIds)
            ->with('causer')
            ->latest()
            ->paginate(30);

        return view('activity.index', compact('activity'));
    }
}
