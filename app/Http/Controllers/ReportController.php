<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\MonthlyReportService;
use App\Support\Month;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** How a month went: money in and out, trips travelled and the profit on them. */
class ReportController extends Controller
{
    public function monthly(Request $request, MonthlyReportService $reports): View
    {
        $this->authorize('viewAny', Booking::class);
        $month = Month::fromRequest($request);

        return view('reports.monthly', [
            'report' => $reports->for($month),
            'before' => $reports->for($month->subMonth()),
        ]);
    }

    public function export(Request $request, MonthlyReportService $reports): StreamedResponse
    {
        $this->authorize('viewAny', Booking::class);
        $month = Month::fromRequest($request);
        $bookings = $reports->travelled($month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString());

        return response()->streamDownload(function () use ($bookings) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel reads the file as UTF-8.
            fputcsv($out, ['Trip', 'Booking', 'Customer', 'Destination', 'Starts', 'Ends', 'Staff', 'Customer price', 'Supplier cost', 'Profit', 'Profit %', 'Tax', 'Customer paid', 'Still to get', 'Profit note']);

            foreach ($bookings as $booking) {
                $trip = $booking->trip;
                fputcsv($out, array_map(fn ($value) => Month::csvCell($value), [
                    $trip->number, $booking->number, $booking->customer->name, $trip->destination,
                    $trip->start_date?->toDateString(), $trip->end_date?->toDateString(), $booking->owner?->name,
                    $booking->totalSellPrice(), $booking->supplierCost(), $booking->profit(), $booking->profitPercent(),
                    $booking->taxAmount(), $booking->totalPaid(), $booking->amountRemaining(), $booking->profitUnknownReason(),
                ]));
            }

            fclose($out);
        }, 'trips-'.$month->format('Y-m').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
