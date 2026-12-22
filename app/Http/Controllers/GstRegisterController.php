<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\GstRegisterService;
use Carbon\CarbonImmutable;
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
        $month = $this->month($request);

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
        $month = $this->month($request);
        $rows = $register->rows($month);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel reads the file as UTF-8.
            fputcsv($out, GstRegisterService::COLUMNS);

            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($value) => $this->cell($value), [
                    $row['date'], $row['type'], $row['number'], $row['against'], $row['customer'], $row['gstin'], $row['place'], $row['sac'],
                    $row['taxable'], $row['rate'], $row['cgst'], $row['sgst'], $row['igst'], $row['total'], $row['status'],
                ]));
            }

            fclose($out);
        }, 'sales-register-'.$month->format('Y-m').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** "2026-12", or this month when missing or malformed. */
    private function month(Request $request): CarbonImmutable
    {
        $value = $request->query('month');

        if (is_string($value) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $m) && (int) $m[1] >= 2000 && (int) $m[1] <= 2100) {
            return CarbonImmutable::create((int) $m[1], (int) $m[2], 1)->startOfMonth();
        }

        return CarbonImmutable::now()->startOfMonth();
    }

    /** Text that a spreadsheet would run as a formula is quoted; numbers stay numbers. */
    private function cell(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
