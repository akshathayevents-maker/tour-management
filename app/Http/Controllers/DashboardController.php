<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\CustomerPayment;
use App\Models\Enquiry;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\User;
use App\Services\DashboardOperationsService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardOperationsService $operations): View
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return view('dashboard');
        }

        $overdueCount = FollowUp::query()->overdue()->count();
        $todayCount = FollowUp::query()->dueToday()->count();

        $newLeadsCount = Lead::query()->where('created_at', '>=', now()->subDays(7))->count();
        $newEnquiriesCount = Enquiry::query()->where('created_at', '>=', now()->subDays(7))->count();

        // Real daily buckets for the KPI sparklines — whereDate() per day
        // rather than a raw DATE() groupBy, so it stays driver-agnostic
        // across pgsql (dev) and sqlite (tests) without hand-rolled SQL.
        $leadsTrend = collect(range(6, 0))->map(
            fn (int $daysAgo) => Lead::query()->whereDate('created_at', now()->subDays($daysAgo)->toDateString())->count()
        )->all();

        $enquiriesTrend = collect(range(6, 0))->map(
            fn (int $daysAgo) => Enquiry::query()->whereDate('created_at', now()->subDays($daysAgo)->toDateString())->count()
        )->all();

        $paymentsTrend = collect(range(6, 0))->map(
            fn (int $daysAgo) => (float) CustomerPayment::query()
                ->whereDate('paid_at', now()->subDays($daysAgo)->toDateString())
                ->whereNull('voided_at')
                ->sum('amount')
        )->all();

        $enquiryStatusBreakdown = Enquiry::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->all();

        $leadStatusBreakdown = Lead::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->all();

        // "Only mine" is remembered, so nobody has to choose it every morning.
        if (in_array($request->query('desk'), ['mine', 'everyone'], true)) {
            $request->session()->put('desk', $request->query('desk'));
        }
        $hasTeam = User::query()->where('company_id', $user->company_id)->where('is_active', true)->count() > 1;
        $onlyMine = $hasTeam && $request->session()->get('desk') === 'mine';

        $actionDesk = $operations->actionDesk($onlyMine ? $user->id : null);
        $departures = $operations->departures();
        $opportunities = $operations->opportunities();

        $todayCustomerPayments = CustomerPayment::query()
            ->whereDate('paid_at', now()->toDateString())
            ->whereNull('voided_at')
            ->with(['booking.customer', 'booking.trip'])
            ->latest('paid_at')
            ->limit(10)
            ->get();

        $todayCustomerPaymentTotal = (float) CustomerPayment::query()
            ->whereDate('paid_at', now()->toDateString())
            ->whereNull('voided_at')
            ->sum('amount');

        $recentBookings = Booking::query()
            ->with(['customer', 'trip', 'items', 'payments', 'invoices'])
            ->latest()
            ->limit(5)
            ->get();

        // Real activity-log feed scoped by causer (every log() call in this
        // app is causedBy() the acting user, and users belong to one
        // company) — avoids a per-subject-type join across the polymorphic
        // `subject` relation since activity_log itself has no company_id.
        $companyUserIds = User::query()->where('company_id', $user->company_id)->pluck('id');
        $recentActivityQuery = Activity::query()
            ->where('causer_type', User::class)
            ->whereIn('causer_id', $companyUserIds);
        $totalActivityCount = (clone $recentActivityQuery)->count();
        $recentActivity = $recentActivityQuery->with('causer')->latest()->limit(8)->get();
        $activityByDay = $operations->activityByDay($recentActivity);

        return view('dashboard', compact(
            'overdueCount', 'todayCount', 'totalActivityCount',
            'newLeadsCount', 'newEnquiriesCount',
            'leadsTrend', 'enquiriesTrend', 'paymentsTrend', 'enquiryStatusBreakdown', 'leadStatusBreakdown',
            'actionDesk', 'hasTeam', 'onlyMine', 'departures', 'opportunities', 'recentActivity', 'activityByDay',
            'todayCustomerPayments', 'todayCustomerPaymentTotal', 'recentBookings',
        ));
    }
}
