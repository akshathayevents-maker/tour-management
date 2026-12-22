@extends('layouts.app')

@section('title', 'Reports')

@section('content')
@php
    $month = $report['month'];
    $label = $month->format('F Y');
    $prev = $month->subMonth();
    $money = fn (float $value) => number_format($value, 0);
    // "+12% on Nov", so the owner sees the direction at a glance.
    $versus = function (float $now, float $then) use ($prev): string {
        if (abs($now - $then) < 0.5) {
            return 'Same as '.$prev->format('M');
        }
        if (abs($then) < 0.5) {
            return 'Nothing in '.$prev->format('M');
        }
        $change = ($now - $then) / abs($then) * 100;

        return ($change > 0 ? '+' : '−').number_format(abs($change), 0).'% on '.$prev->format('M');
    };
    $rowsShown = 50;
    $list = $report['bookings']->take($rowsShown);
@endphp
<div class="dash bk">
    <x-ix.head title="Reports">
        @if ($report['trips'])
            In {{ $label }}, <strong>{{ $report['trips'] }}</strong> {{ Str::plural('trip', $report['trips']) }} travelled{{ $report['profitKnown'] ? ' and earned you ' : '' }}@if ($report['profitKnown'])<strong>{{ $money($report['profit']) }}</strong>@endif.
        @else
            No trips travelled in {{ $label }}.
        @endif
        <x-slot:actions>
            @if ($report['trips'])
                <a href="{{ route('reports.monthly.export', ['month' => $month->format('Y-m')]) }}" class="bk-hero-btn is-main">Download trips for Excel</a>
            @endif
        </x-slot:actions>
    </x-ix.head>

    <form method="GET" action="{{ route('reports.monthly') }}" class="reg-month">
        <a href="{{ route('reports.monthly', ['month' => $prev->format('Y-m')]) }}" class="bk-btn is-small" aria-label="Previous month">&larr; {{ $prev->format('M') }}</a>
        <label class="bk-label">Month
            <input type="month" name="month" value="{{ $month->format('Y-m') }}" class="bk-input" data-auto-submit>
        </label>
        <a href="{{ route('reports.monthly', ['month' => $month->addMonth()->format('Y-m')]) }}" class="bk-btn is-small" aria-label="Next month">{{ $month->addMonth()->format('M') }} &rarr;</a>
    </form>

    <h3 class="rep-title">Trips that travelled in {{ $month->format('F') }}</h3>
    <dl class="cust-stats">
        <div class="hue-blue"><dt>Trips</dt><dd>{{ $report['trips'] }}</dd><dd class="cust-sub">{{ $versus($report['trips'], $before['trips']) }}</dd></div>
        <div class="hue-navy"><dt>Customer price</dt><dd>{{ $money($report['sales']) }}</dd><dd class="cust-sub">Before tax</dd></div>
        <div class="{{ $report['profit'] < 0 ? 'hue-red' : 'hue-green' }}">
            <dt>Profit</dt><dd>{{ $money($report['profit']) }}</dd>
            <dd class="cust-sub">{{ $report['margin'] !== null ? $report['margin'].'% of the price · ' : '' }}{{ $versus($report['profit'], $before['profit']) }}</dd>
        </div>
        <div class="{{ $report['profitUnknown'] ? 'hue-amber' : 'hue-slate' }}">
            <dt>Profit not known</dt><dd>{{ $report['profitUnknown'] }}</dd>
            <dd class="cust-sub">{{ $report['profitUnknown'] ? 'Trips with a missing price, not counted' : 'Every price is in' }}</dd>
        </div>
    </dl>

    <h3 class="rep-title">Money that moved in {{ $month->format('F') }}</h3>
    <dl class="cust-stats">
        <div class="hue-green"><dt>Received from customers</dt><dd>{{ $money($report['received']) }}</dd><dd class="cust-sub">{{ $versus($report['received'], $before['received']) }}</dd></div>
        <div class="hue-amber"><dt>Given back</dt><dd>{{ $money($report['refunded']) }}</dd><dd class="cust-sub">Refunds</dd></div>
        <div class="hue-red"><dt>Paid to suppliers</dt><dd>{{ $money($report['paidOut']) }}</dd><dd class="cust-sub">{{ $versus($report['paidOut'], $before['paidOut']) }}</dd></div>
        <div class="{{ $report['cash'] < 0 ? 'hue-red' : 'hue-blue' }}"><dt>Cash left</dt><dd>{{ $report['cash'] < 0 ? '−' : '' }}{{ $money(abs($report['cash'])) }}</dd><dd class="cust-sub">In, minus refunds and suppliers</dd></div>
    </dl>

    <h3 class="rep-title">New business in {{ $month->format('F') }}</h3>
    <dl class="cust-stats">
        <div class="hue-purple"><dt>Enquiries</dt><dd>{{ $report['enquiries'] }}</dd>
            <dd class="cust-sub">{{ $report['enquiries'] ? $report['enquiriesBooked'].' booked so far ('.round($report['enquiriesBooked'] / $report['enquiries'] * 100).'%)' : $versus(0, $before['enquiries']) }}</dd></div>
        <div class="hue-navy"><dt>New bookings</dt><dd>{{ $report['newBookings'] }}</dd><dd class="cust-sub">{{ $versus($report['newBookings'], $before['newBookings']) }}</dd></div>
        <div class="hue-blue"><dt>Booked value</dt><dd>{{ $money($report['newBookingValue']) }}</dd><dd class="cust-sub">Customer price of new bookings</dd></div>
    </dl>

    @if ($report['trips'])
        <div class="bk-grid is-even">
            @foreach (['destinations' => 'By destination', 'staff' => 'By staff'] as $key => $title)
                <section class="dash-panel is-neutral" aria-labelledby="rep-{{ $key }}">
                    <x-dash.panel-head :id="'rep-'.$key" icon="bookings" :title="$title"
                        :sub="$report[$key]->count() > 8 ? 'Top 8 of '.$report[$key]->count().', by price' : 'Trips that travelled, by price'" />
                    <div class="reg-scroll is-short">
                        <table class="reg-table">
                            <thead><tr><th>{{ $key === 'staff' ? 'Staff' : 'Destination' }}</th><th class="is-num">Trips</th><th class="is-num">Price</th><th class="is-num">Profit</th></tr></thead>
                            <tbody>
                                @foreach ($report[$key]->take(8) as $row)
                                    <tr>
                                        <td>{{ $row['name'] }}</td>
                                        <td class="is-num">{{ $row['trips'] }}</td>
                                        <td class="is-num">{{ $money($row['sales']) }}</td>
                                        <td class="is-num">{{ $money($row['profit']) }}@if ($row['unknown']) <small>{{ $row['unknown'] }} not known</small>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endforeach
        </div>

        <section class="dash-panel is-invoices" aria-labelledby="rep-trips">
            <x-dash.panel-head id="rep-trips" icon="bookings" title="Each trip"
                :sub="$report['trips'] > $rowsShown ? 'Showing '.$rowsShown.' of '.$report['trips'].'. The download has all of them.' : 'Profit is the customer price minus what suppliers charge, before tax'" />
            <div class="reg-scroll">
                <table class="reg-table">
                    <thead><tr><th>Starts</th><th>Trip</th><th>Staff</th><th class="is-num">Price</th><th class="is-num">Supplier cost</th><th class="is-num">Profit</th></tr></thead>
                    <tbody>
                        @foreach ($list as $booking)
                            @php $profit = $booking->profit(); @endphp
                            <tr>
                                <td>{{ $booking->trip->start_date->format('j M') }}</td>
                                <td><a href="{{ route('trips.show', $booking->trip) }}">{{ $booking->customer->name }}, {{ $booking->trip->destination }}</a></td>
                                <td>{{ $booking->owner?->name ?? '—' }}</td>
                                <td class="is-num">{{ $money($booking->totalSellPrice()) }}</td>
                                <td class="is-num">{{ $money($booking->supplierCost()) }}</td>
                                <td class="is-num">
                                    @if ($profit === null)
                                        <small>{{ $booking->profitUnknownReason() }}</small>
                                    @else
                                        <b @class(['rep-loss' => $profit < 0])>{{ $profit < 0 ? '−' : '' }}{{ $money(abs($profit)) }}</b> <small>{{ $booking->profitPercent() }}%</small>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>
@endsection
