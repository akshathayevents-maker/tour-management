@extends('layouts.app')

@section('title', $lead->name)

@section('content')
@php
    $open = ! $lead->isConverted() && $lead->status !== \App\Enums\LeadStatus::Lost;
    $isNew = $open && $lead->status === \App\Enums\LeadStatus::New;
    $people = $lead->travellers_count;
    $whatsApp = \App\Support\WhatsApp::link($lead->phone, "Hello {$lead->name}, thank you for asking".($lead->destination ? " about {$lead->destination}" : '').'.');
    $missing = collect(['Where they want to go' => $lead->destination, 'Which month' => $lead->travel_month, 'How many people' => $people, 'Their budget' => $lead->budget])->filter(fn ($value) => ! $value)->keys();
    $toAsk = $open && $missing->isNotEmpty();
    $waiting = (int) $lead->created_at->copy()->startOfDay()->diffInDays(today());
@endphp

<div class="dash bk">
    <header class="bk-hero">
        <div class="bk-hero-main">
            <x-avatar :name="$lead->name" size="lg" />
            <div class="bk-hero-title">
                <div class="bk-badges">
                    <x-status-badge :color="$lead->status->badgeColor()" :label="$lead->status->label()" />
                    @if ($isNew && $waiting > 0)
                        <span class="dep-countdown {{ $waiting > 1 ? 'is-near' : '' }}">Waiting {{ $waiting }} {{ Str::plural('day', $waiting) }} for a call</span>
                    @endif
                </div>
                <h2>{{ $lead->name }}</h2>
                <p>
                    <a href="tel:{{ preg_replace('/[^\d+]/', '', $lead->phone) }}">{{ $lead->phone }}</a>
                    @if ($lead->isConverted()) &middot; Customer <a href="{{ route('customers.show', $lead->customer) }}"><b>{{ $lead->customer->name }}</b></a> @endif
                </p>
                <p class="bk-hero-meta">Lead #{{ $lead->id }} &middot; Came from {{ $lead->source->label() }} &middot; Asked {{ $lead->created_at->format('j M Y') }}</p>
            </div>
        </div>
        <div class="bk-actions">
            @if ($isNew)
                <form method="POST" action="{{ route('leads.update', $lead) }}">
                    @include('leads._status-form', ['to' => \App\Enums\LeadStatus::Contacted])
                    <button type="submit" class="bk-hero-btn is-main">Mark as contacted</button>
                </form>
                @if ($sameNumber->isEmpty())
                    <form method="POST" action="{{ route('leads.convert', $lead) }}" onsubmit="return confirm('Convert this lead to a customer?');">
                        @csrf
                        <button type="submit" class="bk-hero-btn">Convert to customer</button>
                    </form>
                @endif
            @endif
            @if ($whatsApp) <a href="{{ $whatsApp }}" target="_blank" rel="noopener" class="bk-hero-btn">WhatsApp</a> @endif
            <a href="{{ route('leads.edit', $lead) }}" class="bk-hero-btn">Edit</a>
            @if ($open)
                <details class="bk-fold" @if ($errors->has('lost_reason')) open @endif>
                    <summary class="bk-hero-btn is-danger">Mark as lost</summary>
                    <form method="POST" action="{{ route('leads.update', $lead) }}" class="bk-cancel">
                        @include('leads._status-form', ['to' => \App\Enums\LeadStatus::Lost])
                        <label class="bk-label">Why was it lost?
                            <input name="lost_reason" value="{{ old('lost_reason') }}" required maxlength="2000" placeholder="Price, dates, chose another agency" class="bk-input">
                        </label>
                        <button type="submit" class="bk-btn is-danger">Confirm lost</button>
                    </form>
                </details>
            @endif
        </div>
        @if ($lead->notes) <p class="cust-note"><b>Note</b> {{ $lead->notes }}</p> @endif
    </header>

    <x-owner-bar :record="$lead" type="lead" />

    <x-dash.journey :journey="$journey" />

    @if ($sameNumber->isNotEmpty() && $open)
        <div class="dash-known">
            <div class="dash-known-text">
                <p class="dash-known-title">{{ $sameNumber->count() === 1 ? 'This phone number already belongs to a customer' : 'This phone number already belongs to '.$sameNumber->count().' customers' }}</p>
                <p>Add this lead to them, so their history stays in one place.@if ($sameNumber->count() > 3) Showing the first 3. @endif</p>
            </div>
            @foreach ($sameNumber->take(3) as $match)
                <form method="POST" action="{{ route('leads.convert', $lead) }}">
                    @csrf
                    <input type="hidden" name="customer_id" value="{{ $match->id }}">
                    <button class="dash-known-btn is-main">Add to {{ $match->name }}</button>
                </form>
            @endforeach
            <form method="POST" action="{{ route('leads.convert', $lead) }}" onsubmit="return confirm('Create a second customer with the same phone number?');">
                @csrf
                <input type="hidden" name="new_customer" value="1">
                <button class="dash-known-btn">Create a separate customer</button>
            </form>
        </div>
    @endif

    <dl class="cust-stats">
        <div class="hue-blue">
            <dt>Where to</dt>
            <dd class="is-text">{{ $lead->destination ? Str::ucfirst($lead->destination) : 'Not known' }}</dd>
        </div>
        <div class="hue-purple">
            <dt>When</dt>
            <dd class="is-text">{{ $lead->travel_month?->format('F Y') ?? 'Not known' }}</dd>
        </div>
        <div class="hue-navy">
            <dt>Travellers</dt>
            <dd class="{{ $people ? '' : 'is-text' }}">{{ $people ?: 'Not known' }}</dd>
        </div>
        <div class="hue-green">
            <dt>Their budget</dt>
            <dd class="{{ $lead->budget ? '' : 'is-text' }}">{{ $lead->budget ? number_format($lead->budget, 0) : 'Not known' }}</dd>
            @if ($lead->budget && $people > 1) <dd class="cust-sub">{{ number_format($lead->budget / $people, 0) }} per person</dd> @endif
        </div>
    </dl>

    <div class="{{ $toAsk || $activityTotal ? 'bk-grid' : 'bk-col' }}">
        <div class="bk-col">
            @if ($lead->isConverted())
                <section class="dash-panel is-opportunities" aria-labelledby="came-title">
                    <x-dash.panel-head id="came-title" icon="opportunities" title="What came of it"
                        :sub="$lead->enquiries->isEmpty() ? null : $lead->enquiries->count().' '.Str::plural('enquiry', $lead->enquiries->count())">
                        <a href="{{ route('customers.show', $lead->customer) }}" class="dash-link">Full history</a>
                    </x-dash.panel-head>
                    @if ($lead->enquiries->isEmpty())
                        <p class="dash-none">No enquiry came from this lead.</p>
                    @else
                        <div class="cust-scroll">
                            @foreach ($lead->enquiries->sortByDesc('id') as $enquiry)
                                @php $live = $enquiry->trip?->bookings->first(fn ($booking) => $booking->isBillable()); @endphp
                                <a href="{{ route('enquiries.show', $enquiry) }}" class="cust-row">
                                    <span class="ix-tag hue-amber">Enquiry</span>
                                    <span class="bk-pay-main">
                                        <span class="desk-title">{{ Str::ucfirst($enquiry->destination) }}</span>
                                        <span class="desk-context">{{ collect(['Asked '.$enquiry->created_at->format('j M Y'), $enquiry->travelLabel() ? 'Travel '.$enquiry->travelLabel() : null, $enquiry->lost_reason])->filter()->join(' · ') }}</span>
                                        @if ($live) <span class="desk-context"><span class="is-ok">Booked, #{{ $live->id }}</span></span>
                                        @elseif ($enquiry->trip) <span class="desk-context">Trip planned</span> @endif
                                    </span>
                                    @if ($live && $live->totalSellPrice() > 0) <b class="bk-amount">{{ number_format($live->totalSellPrice(), 0) }}</b> @endif
                                    <x-status-badge :color="$enquiry->status->badgeColor()" :label="$enquiry->status->label()" />
                                </a>
                            @endforeach
                        </div>
                    @endif
                </section>
            @endif
            @include('follow_ups._panel', ['subjectType' => 'lead', 'subjectId' => $lead->id, 'hideSubject' => true, 'placeholder' => 'e.g. Call back after 6 PM'])
        </div>
        @if ($toAsk || $activityTotal)
            <div class="bk-col">
                @if ($toAsk)
                    <section class="dash-panel is-opportunities" aria-labelledby="ask-title">
                        <x-dash.panel-head id="ask-title" icon="checklist" title="Still to ask">
                            <a href="{{ route('leads.edit', $lead) }}" class="dash-link">Add answers</a>
                        </x-dash.panel-head>
                        <ul class="lead-ask">
                            @foreach ($missing as $question) <li>{{ $question }}</li> @endforeach
                        </ul>
                    </section>
                @endif
                @if ($activityTotal) <x-dash.activity-log :activities="$activities" :total="$activityTotal" /> @endif
            </div>
        @endif
    </div>
</div>
@endsection
