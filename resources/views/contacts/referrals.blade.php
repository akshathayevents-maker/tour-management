@extends('layouts.app')

@section('title', 'Referral performance')

@section('content')
@php
    $money = fn (float $value) => number_format($value, 0);
    $span = Str::lcfirst(App\Services\ReferralStatsService::PERIODS[$period]);
    $label = function ($row) use ($by) {
        return match ($by) {
            'type' => App\Enums\ReferralType::tryFrom((string) $row->group_label)?->label() ?? 'Not set',
            'source' => App\Enums\LeadSource::tryFrom((string) $row->group_label)?->label() ?? 'Not recorded',
            'destination' => Str::ucfirst($row->group_label),
            default => $row->group_label,
        };
    };
    $sortLink = fn (string $key) => request()->fullUrlWithQuery(['sort' => $key]);
    $commission = $by === 'contact' && $rows->contains(fn ($row) => ($row->owed ?? 0) > 0 || ($row->paid ?? 0) > 0);
@endphp

<div class="dash bk ct">
    <x-ix.head title="Referral performance">
        @if ($totals->referred === 0)
            No referred enquiries {{ $span === 'all time' ? 'yet' : 'in the '.$span }}.
        @else
            {{ $totals->referred }} referred {{ Str::plural('enquiry', $totals->referred) }} {{ $span === 'all time' ? 'so far' : 'in the '.$span }}:
            <strong>{{ $totals->won }}</strong> booked, {{ $totals->lost }} lost, {{ $totals->open }} open.
        @endif
        <x-slot:actions><a href="{{ route('contacts.overview', ['period' => $period]) }}" class="bk-hero-btn">Back to overview</a></x-slot:actions>
    </x-ix.head>

    @include('contacts._tabs', ['periods' => true])

    <div class="ct-groups" role="group" aria-label="Group the figures by">
        <span class="desk-context">Group by</span>
        @foreach (App\Services\ReferralStatsService::GROUPS as $key => $name)
            <a href="{{ request()->fullUrlWithQuery(['by' => $key]) }}" @if ($by === $key) aria-current="true" @endif>{{ $name }}</a>
        @endforeach
    </div>

    <section class="dash-panel is-departures" aria-labelledby="ref-title">
        <x-dash.panel-head id="ref-title" icon="opportunities" :title="'By '.Str::lower(App\Services\ReferralStatsService::GROUPS[$by])"
            :sub="$total === 0 ? null : ($total > $rows->count() ? 'Showing the top '.$rows->count().' of '.$total : $total.' '.Str::plural('row', $total))">
            <span class="sort-links" role="group" aria-label="Order by">
                @foreach (['referred' => 'Enquiries', 'booked_value' => 'Booked value', 'rate' => 'Turned into bookings', 'collected' => 'Cash'] as $key => $name)
                    <a href="{{ $sortLink($key) }}" @if ($sort === $key) aria-current="true" @endif>{{ $name }}</a>
                @endforeach
            </span>
        </x-dash.panel-head>

        @if ($rows->isEmpty())
            <p class="dash-none">Nothing to show {{ $span === 'all time' ? 'yet' : 'for the '.$span }}.@if ($by === 'campaign') {{ '' }} No referred enquiry names a campaign.@endif</p>
        @else
            <div class="reg-scroll">
                <table class="reg-table ct-ref">
                    <thead>
                        <tr>
                            <th scope="col">{{ App\Services\ReferralStatsService::GROUPS[$by] }}</th>
                            <th scope="col" class="is-num">Enquiries</th>
                            <th scope="col" class="is-num">Booked</th>
                            <th scope="col" class="is-num">Lost</th>
                            <th scope="col" class="is-num">Open</th>
                            <th scope="col" class="is-num">Turned into bookings</th>
                            <th scope="col" class="is-num">Bookings</th>
                            <th scope="col" class="is-num">Booked value</th>
                            <th scope="col" class="is-num">Cash collected</th>
                            @if ($commission) <th scope="col" class="is-num">Commission</th> @endif
                            <th scope="col">Last referral</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <th scope="row">
                                    @if ($by === 'contact' && $row->contact)
                                        <a href="{{ route('contacts.show', $row->contact) }}">{{ $row->contact->name }}</a>
                                        <small>{{ $row->contact->category->label() }}@unless ($row->contact->is_active) · inactive @endunless</small>
                                    @else
                                        {{ $label($row) }}
                                    @endif
                                </th>
                                <td class="is-num">{{ $row->referred }}</td>
                                <td class="is-num">{{ $row->won }}</td>
                                <td class="is-num">{{ $row->lost }}</td>
                                <td class="is-num">{{ $row->open }}</td>
                                <td class="is-num">{{ $row->rate !== null ? $row->rate.'%' : '—' }}</td>
                                <td class="is-num">{{ $row->bookings }}</td>
                                <td class="is-num">{{ $money($row->booked_value) }}</td>
                                <td class="is-num">{{ $money($row->collected) }}</td>
                                @if ($commission)
                                    <td class="is-num">
                                        @if (($row->owed ?? 0) > 0) <span class="is-open">{{ $money($row->owed) }} owed</span> @endif
                                        @if (($row->paid ?? 0) > 0) <small>{{ $money($row->paid) }} paid</small> @endif
                                    </td>
                                @endif
                                <td>{{ $row->last_referral?->format('j M Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <dl class="ct-defs">
        <div><dt>Booked</dt><dd>Enquiries whose trip has a booking that is not cancelled. A trip with two bookings still counts once here.</dd></div>
        <div><dt>Lost</dt><dd>Marked lost or cancelled, or every booking was cancelled.</dd></div>
        <div><dt>Turned into bookings</dt><dd>Booked ÷ (booked + lost). Open enquiries are not counted until decided.</dd></div>
        <div><dt>Booked value</dt><dd>Price of the services on bookings that are not cancelled, before tax. Not money received.</dd></div>
        <div><dt>Cash collected</dt><dd>Money received on those bookings, less refunds.</dd></div>
        <div><dt>Commission</dt><dd>Recorded by hand on each referral. It never changes profit, invoices or balances.</dd></div>
    </dl>
</div>
@endsection
