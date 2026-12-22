<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\GstRegisterService;
use App\Support\Month;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The month's invoices and credit notes, on screen and as a spreadsheet for the accountant. */
class GstRegisterController extends Controller
{
    private const SHOWN = 200;

    public function index(Request $request, GstRegisterService $register): View
    {
        $this->authorize('viewAny', Booking::class);
        $month = Month::fromRequest($request);

        return view('gst_register.index', [
            'month' => $month,
            'totals' => $register->totals($month),
            'rows' => $register->rows($month, self::SHOWN),
            'shown' => self::SHOWN,
            'company' => $request->user()->company,
        ]);
    }

    public function export(Request $request, GstRegisterService $register): StreamedResponse
    {
        $this->authorize('viewAny', Booking::class);
        $month = Month::fromRequest($request);
        $rows = $register->rows($month);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel reads the file as UTF-8.
            fputcsv($out, GstRegisterService::COLUMNS);

            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($value) => Month::csvCell($value), [
                    $row['date'], $row['type'], $row['number'], $row['against'], $row['customer'], $row['gstin'], $row['place'], $row['sac'],
                    $row['taxable'], $row['rate'], $row['cgst'], $row['sgst'], $row['igst'], $row['total'], $row['status'],
                ]));
            }

            fclose($out);
        }, 'sales-register-'.$month->format('Y-m').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
