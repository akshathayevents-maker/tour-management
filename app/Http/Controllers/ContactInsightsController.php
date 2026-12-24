<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\ReferralCommission;
use App\Services\ContactInsightsService;
use App\Services\ReferralStatsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Who brings in business: the overview and the referral figures. */
class ContactInsightsController extends Controller
{
    public function overview(Request $request, ReferralStatsService $stats, ContactInsightsService $insights): View
    {
        $this->authorize('viewAny', Contact::class);

        $period = $this->period($request);
        $from = ReferralStatsService::periodStart($period);

        return view('contacts.overview', [
            'period' => $period,
            'everyone' => Contact::query()->count(),
            'totals' => $stats->totals($from),
            'allEnquiries' => $stats->totals($from, referredOnly: false),
            'next' => $insights->nextActions(),
            ...$insights->overview($from),
        ]);
    }

    public function referrals(Request $request, ReferralStatsService $stats): View
    {
        $this->authorize('viewAny', Contact::class);

        $period = $this->period($request);
        $by = array_key_exists($request->query('by'), ReferralStatsService::GROUPS) ? $request->query('by') : 'contact';
        $sort = in_array($request->query('sort'), ['referred', 'booked_value', 'rate', 'collected'], true) ? $request->query('sort') : 'referred';

        $rows = $stats->grouped($by, ReferralStatsService::periodStart($period));
        $rows = $rows->sortByDesc(fn ($row) => [$row->{$sort} ?? -1, $row->referred])->values();
        $total = $rows->count();
        $shown = $rows->take(50);

        if ($by === 'contact') {
            $contacts = Contact::query()->findMany($shown->pluck('group_key'))->keyBy('id');
            $commission = ReferralCommission::query()->whereIn('contact_id', $shown->pluck('group_key'))
                ->toBase()->groupBy('contact_id', 'status')->selectRaw('contact_id, status, sum(amount) as total')->get()
                ->groupBy('contact_id');
            $shown->each(function ($row) use ($contacts, $commission) {
                $row->contact = $contacts[$row->group_key] ?? null;
                $row->owed = (float) ($commission[$row->group_key] ?? collect())->firstWhere('status', 'owed')?->total;
                $row->paid = (float) ($commission[$row->group_key] ?? collect())->firstWhere('status', 'paid')?->total;
            });
        }

        return view('contacts.referrals', [
            'period' => $period,
            'by' => $by,
            'sort' => $sort,
            'rows' => $shown,
            'total' => $total,
            'totals' => $stats->totals(ReferralStatsService::periodStart($period)),
        ]);
    }

    private function period(Request $request): string
    {
        return array_key_exists($request->query('period'), ReferralStatsService::PERIODS) ? $request->query('period') : '12m';
    }
}
