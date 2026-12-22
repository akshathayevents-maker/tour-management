@extends('layouts.app')

@section('title', 'Sales register')

@section('content')
@php
    $label = $month->format('F Y');
    $money = fn ($value) => $value === null ? '—' : number_format($value, 2);
    $hasGst = filled($company?->gstin);
    $count = $totals['invoices'] + $totals['notes'];
@endphp
<div class="dash bk">
    <x-ix.head title="Sales register">
        @if ($count)
            {{ $label }}: <strong>{{ $totals['invoices'] }}</strong> {{ Str::plural('invoice', $totals['invoices']) }}@if ($totals['notes']) and <strong>{{ $totals['notes'] }}</strong> {{ Str::plural('credit note', $totals['notes']) }}@endif. Download it for your accountant to file GST.
        @else
            No invoices in {{ $label }}.
        @endif
        <x-slot:actions>
            @if ($count)
                <a href="{{ route('gst-register.export', ['month' => $month->format('Y-m')]) }}" class="bk-hero-btn is-main">Download for Excel</a>
            @endif
            <a href="{{ route('money') }}" class="bk-hero-btn">Money</a>
        </x-slot:actions>
    </x-ix.head>

    <form method="GET" action="{{ route('gst-register.index') }}" class="reg-month">
        <a href="{{ route('gst-register.index', ['month' => $month->subMonth()->format('Y-m')]) }}" class="bk-btn is-small" aria-label="Previous month">&larr; {{ $month->subMonth()->format('M') }}</a>
        <label class="bk-label">Month
            <input type="month" name="month" value="{{ $month->format('Y-m') }}" class="bk-input" data-auto-submit>
        </label>
        @if ($month->lt(now()->startOfMonth()))
            <a href="{{ route('gst-register.index', ['month' => $month->addMonth()->format('Y-m')]) }}" class="bk-btn is-small" aria-label="Next month">{{ $month->addMonth()->format('M') }} &rarr;</a>
        @endif
    </form>

    @unless ($hasGst)
        <p class="fm-warn reg-note">Your GST number is not saved, so invoices show one plain tax line and no CGST, SGST or IGST. @can('updateSettings', $company)<a href="{{ route('company-settings.edit') }}">Add it in company settings</a> if you are registered.@else Ask your admin to add it if you are registered.@endcan</p>
    @endunless

    @if ($count)
    <dl class="cust-stats">
        <div class="hue-navy"><dt>Taxable value</dt><dd>{{ number_format($totals['taxable'], 2) }}</dd><dd class="cust-sub">After credit notes</dd></div>
        @if ($hasGst)
            <div class="hue-purple"><dt>CGST + SGST</dt><dd>{{ number_format($totals['cgst'] + $totals['sgst'], 2) }}</dd><dd class="cust-sub">{{ number_format($totals['cgst'], 2) }} + {{ number_format($totals['sgst'], 2) }}</dd></div>
            <div class="hue-blue"><dt>IGST</dt><dd>{{ number_format($totals['igst'], 2) }}</dd><dd class="cust-sub">Customers in other states</dd></div>
        @else
            <div class="hue-purple"><dt>Tax</dt><dd>{{ number_format($totals['tax'], 2) }}</dd><dd class="cust-sub">On invoices</dd></div>
        @endif
        <div class="hue-green"><dt>Invoiced in all</dt><dd>{{ number_format($totals['total'], 2) }}</dd><dd class="cust-sub">With tax</dd></div>
    </dl>
    @endif

    <section class="dash-panel is-invoices" aria-labelledby="register-title">
        <x-dash.panel-head id="register-title" icon="bookings" :title="$label"
            :sub="$count > $rows->count() ? 'Showing '.$rows->count().' of '.$count.'. The download has all of them.' : ($count ? 'Credit notes are shown as minus amounts' : null)" />
        @if ($rows->isEmpty())
            <p class="dash-none">Nothing invoiced this month.</p>
        @else
            <div class="reg-scroll">
                <table class="reg-table">
                    <thead>
                        <tr>
                            <th>Date</th><th>Number</th><th>Customer</th>
                            @if ($hasGst) <th>GSTIN</th><th>Place of supply</th> @endif
                            <th class="is-num">Taxable</th>
                            @if ($hasGst) <th class="is-num">CGST</th><th class="is-num">SGST</th><th class="is-num">IGST</th> @else <th class="is-num">Tax</th> @endif
                            <th class="is-num">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr @class(['is-note' => $row['type'] === 'Credit note', 'is-off' => ! $row['counted']])>
                                <td>{{ \Illuminate\Support\Carbon::parse($row['date'])->format('j M') }}</td>
                                <td><a href="{{ $row['url'] }}">{{ $row['number'] }}</a>
                                    @if ($row['against']) <small>against {{ $row['against'] }}</small>
                                    @elseif ($row['status'] !== 'Issued') <small>{{ $row['status'] }}</small> @endif</td>
                                <td>{{ $row['customer'] }}</td>
                                @if ($hasGst) <td>{{ $row['gstin'] ?? 'Not registered' }}</td><td>{{ $row['place'] ?? '—' }}</td> @endif
                                <td class="is-num">{{ $money($row['taxable']) }}</td>
                                @if ($hasGst)
                                    <td class="is-num">{{ $money($row['cgst']) }}</td><td class="is-num">{{ $money($row['sgst']) }}</td><td class="is-num">{{ $money($row['igst']) }}</td>
                                @else
                                    <td class="is-num">{{ $money($row['tax']) }}</td>
                                @endif
                                <td class="is-num"><b>{{ $money($row['total']) }}</b></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($totals['uncounted'])
                <p class="fm-note reg-note">{{ $totals['uncounted'] }} cancelled {{ Str::plural('invoice', $totals['uncounted']) }} without a credit note {{ $totals['uncounted'] === 1 ? 'is' : 'are' }} listed but not counted.</p>
            @endif
        @endif
    </section>
</div>
@endsection
