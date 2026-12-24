@extends('layouts.app')

@section('title', $customer->name)

@section('content')
@php
    $count = fn (string $stage) => $stages->get($stage)?->count() ?? 0;
    $taken = $count('now') + $count('taken');
    $current = $stages->get('now')?->first();
    $next = $stages->get('upcoming')?->first();
    $firstTrip = $stages->only(['now', 'taken'])->flatten(1)->whereNotNull('start_date')->min('start_date');
    $daysToNext = $next ? (int) today()->diffInDays($next->start_date->copy()->startOfDay(), false) : null;
    $whatsApp = \App\Support\WhatsApp::link($customer->whatsapp ?: $customer->phone, "Hello {$customer->name},");
    $paidOnLive = $totalCollected - $collectedOnCancelled;
    $share = $totalBookingValue > 0 ? min(100, max(0, $paidOnLive / $totalBookingValue * 100)) : 0;
    $validPayments = $customerPayments->reject->isVoided()->count();
    $titles = [
        'now' => 'Travelling now', 'upcoming' => 'Coming up', 'undated' => 'Dates not set',
        'taken' => 'Finished trips', 'dropped' => 'Cancelled or never booked',
    ];
    $asked = $customer->enquiries->count() + $openLeads->count() + $quotations->count();
    $customerContact = $customer->contact;
    $referredBy = $customer->enquiries->whereNotNull('referred_by_contact_id')->sortBy('id')->first()?->referrer;
    $sentCount = $customerContact ? $customerContact->referredEnquiries()->count() : 0;
@endphp

<div class="dash bk">
    <header class="bk-hero">
        <div class="bk-hero-main">
            <x-avatar :name="$customer->name" size="lg" />
            <div class="bk-hero-title">
                <div class="bk-badges">
                    @if ($current)
                        <span class="dep-countdown is-live">Travelling now</span>
                    @elseif ($next)
                        <span class="dep-countdown {{ $daysToNext <= 7 ? 'is-near' : '' }}">{{ $daysToNext === 1 ? 'Leaves tomorrow' : "Leaves in {$daysToNext} days" }}</span>
                    @endif
                    @if ($taken > 1) <span class="dep-countdown">Repeat customer</span> @endif
                </div>
                <h2>{{ $customer->name }}</h2>
                <p>
                    @if ($customer->phone) <a href="tel:{{ preg_replace('/[^\d+]/', '', $customer->phone) }}">{{ $customer->phone }}</a> @endif
                    @if ($customer->email) &middot; <a href="mailto:{{ $customer->email }}">{{ $customer->email }}</a> @endif
                    @if ($customer->city || $customer->country) &middot; {{ collect([$customer->city, $customer->country])->filter()->map(fn ($part) => Str::ucfirst($part))->join(', ') }} @endif
                </p>
                <p class="bk-hero-meta">Customer #{{ $customer->number }} &middot; With you since {{ $customer->created_at->format('j M Y') }}
                    @if ($customer->gstin) &middot; GST {{ $customer->gstin }}@if ($customer->billing_name) ({{ $customer->billing_name }})@endif @endif</p>
            </div>
        </div>
        <div class="bk-actions">
            <a href="{{ route('bookings.create', ['customer_id' => $customer->getRouteKey()]) }}" class="bk-hero-btn is-main">New booking</a>
            <a href="{{ route('enquiries.create', ['customer_id' => $customer->getRouteKey()]) }}" class="bk-hero-btn">New enquiry</a>
            @if ($whatsApp) <a href="{{ $whatsApp }}" target="_blank" rel="noopener" class="bk-hero-btn">WhatsApp</a> @endif
            @can('update', $customer) <a href="{{ route('customers.edit', $customer) }}" class="bk-hero-btn">Edit</a> @endcan
            @if ($customerContact)
                <a href="{{ route('contacts.show', $customerContact) }}" class="bk-hero-btn">Open in Contacts</a>
            @else
                <form method="POST" action="{{ route('contacts.from-customer', $customer) }}">
                    @csrf
                    <button class="bk-hero-btn" title="Track the people they refer to you">Add to Contacts</button>
                </form>
            @endif
        </div>
        @if ($referredBy || $sentCount)
            <p class="cust-note ct-cust-ref">
                @if ($referredBy) <b>Referred by</b> <a href="{{ route('contacts.show', $referredBy) }}">{{ $referredBy->name }}</a>@if ($sentCount) &middot; @endif @endif
                @if ($sentCount) <b>Has referred</b> {{ $sentCount }} {{ Str::plural('enquiry', $sentCount) }} @endif
            </p>
        @endif
        @if ($customer->notes) <p class="cust-note"><b>Note</b> {{ $customer->notes }}</p> @endif
    </header>

    <x-owner-bar :record="$customer" type="customer" />

    <dl class="cust-stats">
        <div class="hue-navy">
            <dt>Trips taken</dt>
            <dd>{{ $taken }}</dd>
            <dd class="cust-sub">{{ $firstTrip ? 'First one in '.$firstTrip->format('M Y') : 'None yet' }}</dd>
        </div>
        <div class="hue-blue">
            <dt>{{ $current ? 'Travelling now' : 'Next trip' }}</dt>
            <dd class="is-text">{{ ($current ?? $next)?->destination ?? 'None planned' }}</dd>
            <dd class="cust-sub">
                @if ($current) {{ $current->end_date ? 'Back on '.$current->end_date->format('j M Y') : 'Left on '.$current->start_date->format('j M Y') }}
                @elseif ($next) {{ $next->start_date->format('j M Y') }}
                @elseif ($count('undated')) {{ $count('undated') }} waiting for dates
                @else Nothing coming up
                @endif
            </dd>
        </div>
        <div class="hue-green">
            <dt>Total booked</dt>
            <dd>{{ number_format($totalBookingValue, 0) }}</dd>
            <dd class="cust-sub">{{ number_format($paidOnLive, 0) }} paid</dd>
        </div>
        <div class="{{ $outstandingBalance > 0 ? 'hue-red' : 'hue-slate' }}">
            <dt>Still owes</dt>
            <dd>{{ number_format($outstandingBalance, 0) }}</dd>
            <dd class="cust-sub">{{ $outstandingBalance > 0 ? 'Across all bookings' : 'Nothing to collect' }}</dd>
        </div>
    </dl>

    <div class="bk-grid">
        <div class="bk-col">
            {{-- ============ Every trip ============ --}}
            <section class="dash-panel is-departures" id="trips" aria-labelledby="trips-title">
                <x-dash.panel-head id="trips-title" icon="departures" title="All trips with you"
                    :sub="$tripTotal === 0 ? null : $tripTotal.' '.Str::plural('trip', $tripTotal).($places->isEmpty() ? '' : '. Been to '.$places->map(fn ($times, $place) => $times > 1 ? $place.' ('.$times.' times)' : $place)->join(', ', ' and '))" />

                @if ($tripTotal === 0)
                    <div class="dash-none">
                        <p>No trips yet.</p>
                        <a href="{{ route('bookings.create', ['customer_id' => $customer->getRouteKey()]) }}" class="bk-btn is-small cust-gap">Make the first booking</a>
                    </div>
                @else
                    <div @if ($tripTotal > 12) class="cust-trips" tabindex="0" role="region" aria-labelledby="trips-title" @endif>
                        @foreach ($stages as $stage => $group)
                            <h4 class="cust-stage is-{{ $stage }}">{{ $titles[$stage] }} <span>{{ $group->count() }}</span></h4>
                            @foreach ($group as $trip)
                                @include('customers._trip')
                            @endforeach
                        @endforeach
                    </div>
                @endif
            </section>

            {{-- ============ What they asked for ============ --}}
            <section class="dash-panel is-opportunities" aria-labelledby="asked-title">
                <x-dash.panel-head id="asked-title" icon="opportunities" title="Enquiries and quotations"
                    :sub="$asked ? collect([$openLeads->count() ? $openLeads->count().' '.Str::plural('lead', $openLeads->count()) : null, $customer->enquiries->count() ? $customer->enquiries->count().' '.Str::plural('enquiry', $customer->enquiries->count()) : null, $quotations->count() ? $quotations->count().' '.Str::plural('quotation', $quotations->count()) : null])->filter()->join(', ') : null" />
                @if ($asked === 0)
                    <p class="dash-none">No enquiries or quotations. Bookings made directly do not need one.</p>
                @else
                    <div class="cust-scroll">
                        @foreach ($openLeads as $lead)
                            <a href="{{ route('leads.show', $lead) }}" class="cust-row">
                                <span class="ix-tag hue-blue">Lead</span>
                                <span class="bk-pay-main"><span class="desk-title">{{ $lead->destination ?: 'Destination not known' }}</span><span class="desk-context">Asked {{ $lead->created_at->format('j M Y') }}{{ $lead->lost_reason ? ' · '.$lead->lost_reason : '' }}</span></span>
                                <x-status-badge :color="$lead->status->badgeColor()" :label="$lead->status->label()" />
                            </a>
                        @endforeach
                        @foreach ($customer->enquiries as $enquiry)
                            <a href="{{ route('enquiries.show', $enquiry) }}" class="cust-row">
                                <span class="ix-tag hue-amber">Enquiry</span>
                                <span class="bk-pay-main">
                                    <span class="desk-title">{{ $enquiry->destination }}</span>
                                    <span class="desk-context">{{ collect(['Asked '.$enquiry->created_at->format('j M Y'), $enquiry->travelLabel() ? 'Travel '.$enquiry->travelLabel() : null, $enquiry->lost_reason])->filter()->join(' · ') }}</span>
                                    @if ($tripByEnquiryId->has($enquiry->id)) <span class="desk-context"><span class="is-ok">Became a trip</span></span> @endif
                                </span>
                                <x-status-badge :color="$enquiry->status->badgeColor()" :label="$enquiry->status->label()" />
                            </a>
                        @endforeach
                        @foreach ($quotations as $quotation)
                            @foreach ($quotation->versions->sortByDesc('version_number') as $version)
                                <a href="{{ route('quotation-versions.show', $version) }}" class="cust-row">
                                    <span class="ix-tag hue-purple">Quotation</span>
                                    <span class="bk-pay-main">
                                        <span class="desk-title">{{ $quotation->trip->destination }}</span>
                                        <span class="desk-context">Version {{ $version->version_number }} &middot; {{ $version->sent_at ? 'Sent '.$version->sent_at->format('j M Y') : 'Made '.$version->created_at->format('j M Y').', not sent' }}</span>
                                    </span>
                                    <b class="bk-amount">{{ number_format($version->totalSellPrice(), 0) }}</b>
                                    <x-status-badge :color="$version->status->badgeColor()" :label="$version->status->label()" />
                                </a>
                            @endforeach
                        @endforeach
                    </div>
                @endif
            </section>
        </div>

        <div class="bk-col">
            {{-- ============ Payments ============ --}}
            <section class="dash-panel is-money" id="payments" aria-labelledby="payments-title">
                <x-dash.panel-head id="payments-title" icon="payments" title="Payments"
                    :sub="$validPayments ? $validPayments.' '.Str::plural('payment', $validPayments).', '.number_format($totalCollected, 0).' received' : null" />
                @if ($totalBookingValue > 0)
                    <div class="cust-paid">
                        <span class="ix-pay"><b>{{ number_format($paidOnLive, 0) }}</b> of {{ number_format($totalBookingValue, 0) }} paid <span class="dep-bar"><span style="width: {{ $share }}%"></span></span></span>
                    </div>
                @endif
                @if ($collectedOnCancelled > 0)
                    <p class="cust-refund">{{ number_format($collectedOnCancelled, 0) }} was received on cancelled bookings. Check if it has to be refunded.</p>
                @endif
                @if ($customerPayments->isEmpty())
                    <p class="dash-none">No payments yet.</p>
                @else
                    <div class="cust-scroll">
                        @foreach ($customerPayments as $payment)
                            <a href="{{ route('bookings.show', \App\Models\Booking::keyFor($payment->booking_id)) }}" class="cust-row {{ $payment->isVoided() ? 'is-void' : '' }}">
                                <span class="bk-pay-main">
                                    <span class="desk-title">{{ $payment->paid_at->format('j M Y') }}</span>
                                    <span class="desk-context">{{ collect([$payment->method?->label(), $payment->reference, 'Booking #'.$payment->booking->number])->filter()->join(' · ') }}</span>
                                    @if ($payment->isVoided()) <span class="desk-context">Voided{{ $payment->voided_reason ? ': '.$payment->voided_reason : '' }}</span> @endif
                                </span>
                                <b class="bk-amount">{{ number_format($payment->amount, 2) }}</b>
                            </a>
                        @endforeach
                    </div>
                @endif
            </section>

            @include('follow_ups._panel', ['subjectType' => 'customer', 'subjectId' => $customer->id, 'placeholder' => 'e.g. Ask how the trip went'])
        </div>
    </div>

    {{-- ============ Everything, in date order ============ --}}
    <section class="dash-panel is-activity cust-history" id="history" aria-labelledby="history-title">
        <x-dash.panel-head id="history-title" icon="activity" title="Full history"
            :sub="$timelineTotal > $timeline->count() ? 'Showing the latest '.$timeline->count().' of '.number_format($timelineTotal).' entries' : number_format($timelineTotal).' '.Str::plural('entry', $timelineTotal).', latest first'">
            @if ($timelineTotal > $timeline->count())
                <a href="{{ route('customers.show', ['customer' => $customer, 'history' => 'all']) }}#history" class="dash-link">Show all</a>
            @endif
        </x-dash.panel-head>
        <div class="cust-log" tabindex="0" role="region" aria-labelledby="history-title">
            @foreach ($timeline->groupBy(fn ($event) => $event['at']->format('F Y')) as $month => $events)
                <h4>{{ $month }}</h4>
                <ol>
                    @foreach ($events as $event)
                        <li class="hue-{{ $event['hue'] }} {{ $event['void'] ? 'is-void' : '' }}">
                            <time datetime="{{ $event['at']->toDateString() }}">{{ $event['at']->format('j M') }}</time>
                            <span class="ix-tag">{{ $event['kind'] }}</span>
                            <div class="bk-pay-main">
                                @if ($event['url']) <a href="{{ $event['url'] }}" class="desk-title">{{ $event['title'] }}</a>
                                @else <span class="desk-title">{{ $event['title'] }}</span> @endif
                                @if ($event['context']) <span class="desk-context">{{ $event['context'] }}</span> @endif
                            </div>
                            @if ($event['amount'] !== null) <b class="bk-amount">{{ number_format($event['amount'], 0) }}</b> @endif
                        </li>
                    @endforeach
                </ol>
            @endforeach
        </div>
    </section>
</div>
@endsection
