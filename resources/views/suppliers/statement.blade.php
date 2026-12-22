<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Statement · {{ $supplier->name }} · {{ $company->name }}</title>
    @vite(['resources/css/app.css', 'resources/js/print.js'])
    <style>
        @media print {
            .no-print { display: none !important; }
            body { background: #fff !important; }
            .print-page { box-shadow: none !important; margin: 0 !important; border: none !important; }
        }
        @page { size: A4; margin: 16mm 14mm; }
        body { background: #f1f0ec; }
        .print-page { max-width: 210mm; margin: 24px auto; background: #fff; border: 1px solid #e2e8f0; }
        table { border-collapse: collapse; width: 100%; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
    </style>
</head>
<body class="text-slate-900">
    @php $rows = $statement['rows']; @endphp

    {{-- Staff-only bar: nothing in it is printed. --}}
    <div class="no-print sticky top-0 z-10 bg-white border-b border-slate-200 px-6 py-3 flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('suppliers.show', $supplier) }}" class="text-sm text-slate-500 hover:text-slate-900">&larr; Back to {{ $supplier->name }}</a>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('suppliers.statement', [$supplier, 'show' => $everything ? null : 'all']) }}" class="text-sm text-slate-600 underline">{{ $everything ? 'Only what is still open' : 'Show everything ('.$statement['all'].')' }}</a>
            @if ($whatsApp) <a href="{{ $whatsApp }}" target="_blank" rel="noopener" class="rounded-md border border-slate-300 text-sm font-semibold px-4 py-2 hover:bg-slate-50">Send on WhatsApp</a> @endif
            <button type="button" data-print class="rounded-md bg-brand-700 text-white text-sm font-semibold px-4 py-2 hover:bg-brand-800">Print</button>
        </div>
    </div>

    <div class="print-page px-10 py-10 sm:px-14 sm:py-12">
        <div class="flex items-start justify-between border-b border-slate-200 pb-6 mb-6">
            <x-print-company :company="$company" />
            <div class="text-right">
                <p class="text-[11px] font-semibold uppercase tracking-widest text-slate-400">Supplier statement</p>
                <p class="text-lg font-semibold text-slate-900">{{ $supplier->name }}</p>
                <p class="text-xs text-slate-500 mt-0.5">As of {{ now()->format('d M Y') }}</p>
            </div>
        </div>

        <dl class="grid grid-cols-3 gap-4 mb-8 text-sm">
            <div class="rounded-md border border-slate-200 p-3"><dt class="text-slate-500">You charged us</dt><dd class="text-lg font-semibold tabular-nums">{{ number_format($statement['charged'], 2) }}</dd></div>
            <div class="rounded-md border border-slate-200 p-3"><dt class="text-slate-500">We paid you</dt><dd class="text-lg font-semibold tabular-nums">{{ number_format($statement['paid'], 2) }}</dd></div>
            <div class="rounded-md border border-slate-200 p-3"><dt class="text-slate-500">Still to pay you</dt><dd class="text-lg font-semibold tabular-nums">{{ number_format($statement['left'], 2) }}</dd>
                @if ($statement['unknown']) <dd class="text-xs text-slate-500">plus {{ $statement['unknown'] }} {{ Str::plural('amount', $statement['unknown']) }} to confirm</dd> @endif</div>
        </dl>

        @if ($rows->isEmpty())
            <p class="text-sm text-slate-600">{{ $everything ? 'No services with this supplier yet.' : 'Nothing is open: every service is paid in full.' }}</p>
        @else
            <p class="text-[11px] font-semibold uppercase tracking-widest text-slate-400 mb-2">{{ $everything ? 'All services' : 'Services not fully paid' }}</p>
            <table class="text-sm">
                <thead>
                    <tr class="border-b-2 border-slate-300 text-left text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                        <th class="py-2 pr-3">Date</th>
                        <th class="py-2 pr-3">Service</th>
                        <th class="py-2 pr-3 text-right">Charged</th>
                        <th class="py-2 pr-3 text-right">Paid</th>
                        <th class="py-2 text-right">Left</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr class="border-b border-slate-100 align-top">
                            <td class="py-2.5 pr-3 whitespace-nowrap">{{ $row['date']?->format('d M Y') ?? 'No date' }}</td>
                            <td class="py-2.5 pr-3">
                                <span class="font-medium">{{ $row['service'] }}</span>
                                <span class="block text-xs text-slate-500">{{ collect([$row['place'], $row['guest'] ? 'Guest: '.$row['guest'] : null, $row['reference'] ? 'Your ref: '.$row['reference'] : null, 'Our booking #'.$row['booking'], $row['cancelled'] ? 'Cancelled' : null])->filter()->join(' · ') }}</span>
                            </td>
                            <td class="py-2.5 pr-3 text-right tabular-nums">{{ $row['charged'] === null ? ($row['cancelled'] ? '—' : 'To confirm') : number_format($row['charged'], 2) }}</td>
                            <td class="py-2.5 pr-3 text-right tabular-nums">{{ number_format($row['paid'], 2) }}</td>
                            <td class="py-2.5 text-right tabular-nums font-medium">{{ $row['left'] === null ? '—' : number_format($row['left'], 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <p class="mt-10 pt-6 border-t border-slate-100 text-[11px] text-slate-400">
            Please tell {{ $company->name }} if anything does not match your records.
        </p>
    </div>
</body>
</html>
