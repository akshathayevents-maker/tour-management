<?php

namespace App\Http\Controllers;

use App\Support\CompanyActivity;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        $activity = CompanyActivity::query($user->company_id)
            ->with('causer')
            ->latest()
            ->paginate(30);

        return view('activity.index', compact('activity'));
    }
}
