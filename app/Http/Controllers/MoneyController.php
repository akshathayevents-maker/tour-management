<?php

namespace App\Http\Controllers;

use App\Enums\BookingItemStatus;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Services\PaymentDueService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MoneyController extends Controller
{
    /**
     * Read-only cross-booking financial summary — "who owes us" and "who
     * we owe" — aggregated in SQL rather than by loading every Booking/
     * BookingItem model, since the formulas below are proven equivalent
     * to Booking::amountRemaining() / BookingItem::amountPayable() (see
     * DashboardTest's consistency assertions and MoneyTest).
     */
    public function __invoke(Request $request, PaymentDueService $paymentsDue): View
    {
        $this->authorize('viewAny', Booking::class);

        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return view('money', [
                'customerBalances' => new LengthAwarePaginator([], 0, 20),
                'supplierBalances' => new LengthAwarePaginator([], 0, 20),
                'customerTotal' => 0.0,
                'supplierTotal' => 0.0,
                'customerSort' => 'outstanding',
                'supplierSort' => 'payable',
                'collectedToday' => 0.0,
                'collectedThisMonth' => 0.0,
            ]);
        }

        $companyId = $user->company_id;

        // Confirmed and completed bookings count, cancelled ones do not:
        // the same rule as Booking::scopeBillable(), which the Dashboard
        // uses, so the two pages can never disagree.
        //
        // Balances come from Booking::balanceDueSql(), the SQL twin of
        // Booking::amountRemaining(): cancelled services and voided
        // payments never count. Overpaid bookings are left out so they
        // cannot hide what the same customer owes on another booking.
        $bookingBalances = DB::table('bookings')
            ->where('bookings.company_id', $companyId)
            ->where('bookings.status', '!=', BookingStatus::Cancelled->value)
            ->where(Booking::balanceDueExpression(), '>', 0)
            ->select('bookings.customer_id', DB::raw(Booking::balanceDueSql().' as remaining'));

        $customerRows = DB::query()->fromSub($bookingBalances, 'b')
            ->join('customers', 'customers.id', '=', 'b.customer_id')
            ->where('customers.company_id', $companyId)
            ->groupBy('customers.id', 'customers.name')
            ->havingRaw('sum(b.remaining) > 0')
            ->select('customers.id as id', 'customers.name as name', DB::raw('sum(b.remaining) as outstanding'), DB::raw('count(*) as uses'))
            ->get();

        $customerTotal = (float) $customerRows->sum('outstanding');

        // The SQL twin of BookingItem::amountPayable(): voided payments never
        // count, and neither do services that are cancelled or have no cost.
        // Overpaid services are left out, like on the Dashboard and the
        // supplier page, so they cannot hide what is owed for another one.
        $itemBalances = DB::table('booking_items')
            ->join('bookings', 'bookings.id', '=', 'booking_items.booking_id')
            ->where('bookings.company_id', $companyId)
            ->where('bookings.status', '!=', BookingStatus::Cancelled->value)
            ->where('booking_items.status', '!=', BookingItemStatus::Cancelled->value)
            ->whereNotNull('booking_items.cost')
            ->where(BookingItem::payableDueExpression(), '>', 0)
            ->select('booking_items.supplier_id', DB::raw(BookingItem::payableDueExpression()->getValue(DB::getQueryGrammar()).' as payable'));

        // Owed, but nobody to list it under yet.
        $withoutSupplier = (float) DB::query()->fromSub((clone $itemBalances)->whereNull('booking_items.supplier_id'), 'i')->sum('i.payable');

        $supplierRows = DB::query()->fromSub($itemBalances, 'i')
            ->join('suppliers', 'suppliers.id', '=', 'i.supplier_id')
            ->where('suppliers.company_id', $companyId)
            ->groupBy('suppliers.id', 'suppliers.name')
            ->havingRaw('sum(i.payable) > 0')
            ->select('suppliers.id as id', 'suppliers.name as name', DB::raw('sum(i.payable) as payable'), DB::raw('count(*) as uses'))
            ->get();

        $supplierTotal = (float) $supplierRows->sum('payable');

        $customerSort = $request->string('customer_sort', 'outstanding')->value();
        $customerRows = $customerSort === 'name'
            ? $customerRows->sortBy('name')->values()
            : $customerRows->sortByDesc('outstanding')->values();

        $supplierSort = $request->string('supplier_sort', 'payable')->value();
        $supplierRows = $supplierSort === 'name'
            ? $supplierRows->sortBy('name')->values()
            : $supplierRows->sortByDesc('payable')->values();

        $customerBalances = $this->paginate($customerRows, $request, 'customer_page');
        $supplierBalances = $this->paginate($supplierRows, $request, 'supplier_page');

        // Real cash-flow context for the "first glance" header — same
        // non-voided CustomerPayment filter DashboardController already
        // uses for todayCustomerPaymentTotal, just company-scoped here via
        // the join instead of the global-scope-applied Eloquent query.
        $collectedToday = (float) DB::table('customer_payments')
            ->join('bookings', 'bookings.id', '=', 'customer_payments.booking_id')
            ->where('bookings.company_id', $companyId)
            ->whereNull('customer_payments.voided_at')
            ->whereDate('customer_payments.paid_at', now()->toDateString())
            ->sum('customer_payments.amount');

        $collectedThisMonth = (float) DB::table('customer_payments')
            ->join('bookings', 'bookings.id', '=', 'customer_payments.booking_id')
            ->where('bookings.company_id', $companyId)
            ->whereNull('customer_payments.voided_at')
            ->whereBetween('customer_payments.paid_at', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
            ->sum('customer_payments.amount');

        $due = $paymentsDue->summary();

        return view('money', compact(
            'due',
            'customerBalances', 'supplierBalances',
            'customerTotal', 'supplierTotal', 'withoutSupplier',
            'customerSort', 'supplierSort',
            'collectedToday', 'collectedThisMonth',
        ));
    }

    private function paginate(Collection $rows, Request $request, string $pageName, int $perPage = 20): LengthAwarePaginator
    {
        // An old link to a page that no longer exists shows the last one.
        $page = max(1, min((int) $request->query($pageName, 1), (int) ceil($rows->count() / $perPage)));

        return new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query(), 'pageName' => $pageName]
        );
    }
}
