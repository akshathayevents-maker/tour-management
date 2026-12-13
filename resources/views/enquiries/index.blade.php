@extends('layouts.app')

@section('title', 'Enquiries')

@section('content')
@inject('ownership', 'App\Services\OwnershipService')
@php
    $staff = $ownership->staff();
    $keys = ['q', 'status', 'follow_up', 'travel', 'owner'];
    $link = fn (array $query) => route('enquiries.index', array_filter([...request()->only($keys), ...$query]));
    $filtered = request()->anyFilled($keys);
@endphp

<div class="dash bk">
    <x-ix.head title="Enquiries">
        @if ($totalEnquiries === 0)
            Every holiday a customer asks about, before it becomes a trip.
        @else
            <strong>{{ number_format($activeEnquiries) }}</strong> being worked on.
            <strong>{{ $conversionRate }}%</strong> of all {{ number_format($totalEnquiries) }} became confirmed.
        @endif
        <x-slot:actions>
            @can('create', \App\Models\Enquiry::class)
                <a href="{{ route('enquiries.create') }}" class="bk-hero-btn is-main">New enquiry</a>
            @endcan
        </x-slot:actions>
    </x-ix.head>

    @if ($totalEnquiries > 0)
        <nav class="ix-stages" aria-label="Filter by stage">
            <x-ix.stage label="All" :count="$totalEnquiries" hue="navy" :href="$link(['status' => null])" :active="! request()->filled('status')" />
            @foreach ($statuses as $status)
                <x-ix.stage :label="$status->label()" :count="$statusCounts[$status->value] ?? 0" :hue="$status->badgeColor()"
                            :href="$link(['status' => $status->value])" :active="request('status') === $status->value" />
            @endforeach
        </nav>
    @endif

    <section class="dash-panel is-action {{ $attentionTotal === 0 ? 'is-clear' : '' }}" aria-labelledby="enq-attention">
        <x-dash.panel-head id="enq-attention" :icon="$attentionTotal === 0 ? 'clear' : 'action'"
            :title="$attentionTotal === 0 ? 'You\'re all caught up' : 'Needs your attention ('.$attentionTotal.')'"
            :sub="$attentionTotal === 0 ? 'No enquiry follow-ups are due today or late.' : 'Follow-ups due today or late, longest wait first'">
            @if ($attentionTotal > $attentionShown)
                <a href="{{ route('follow-ups.index') }}" class="dash-link">Showing {{ $attentionShown }} of {{ number_format($attentionTotal) }}</a>
            @endif
        </x-dash.panel-head>
        @if ($attentionItems->isNotEmpty())
            <ul class="desk-list">
                @foreach ($attentionItems as $row)
                    @php $followUp = $row['followUp']; $enquiry = $followUp->followupable; $late = $row['reason'] === 'overdue'; @endphp
                    <li class="desk-row is-plain relative {{ $late ? 'is-late' : 'is-soon' }}">
                        <span><span class="ix-tag {{ $late ? 'hue-red' : 'hue-amber' }}">{{ $late ? 'Overdue' : 'Today' }}</span></span>
                        <span class="desk-main">
                            <a href="{{ route('enquiries.show', $enquiry) }}" class="desk-title ix-link">{{ $enquiry->customer->name }}, {{ $enquiry->destination }}</a>
                            <span class="desk-context">{{ $followUp->reason ?: 'No reason noted' }}</span>
                        </span>
                        <span class="desk-when desk-relative">{{ $followUp->due_at->diffForHumans() }}</span>
                        @if ($enquiry->customer->phone)
                            <a href="tel:{{ preg_replace('/[^\d+]/', '', $enquiry->customer->phone) }}" class="bk-btn is-small ix-above">Call {{ $enquiry->customer->phone }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="dash-panel is-opportunities" aria-labelledby="enq-list">
        <x-dash.panel-head id="enq-list" icon="opportunities" title="{{ $filtered ? 'Matching enquiries' : 'All enquiries' }}"
            :sub="$enquiries->total() > 0 ? 'Showing '.$enquiries->firstItem().' to '.$enquiries->lastItem().' of '.number_format($enquiries->total()).', newest first' : null" />

        @if ($totalEnquiries > 0)
            <x-ix.tools :action="route('enquiries.index')" placeholder="Customer, phone or destination" :keep="['status']" :filters="['follow_up', 'travel', 'owner']">
                <label class="bk-label">Follow-up
                    <select name="follow_up" class="bk-input" onchange="this.form.submit()">
                        <option value="">Any</option>
                        <option value="overdue" @selected(request('follow_up') === 'overdue')>Overdue</option>
                        <option value="none" @selected(request('follow_up') === 'none')>None planned ({{ $unplannedCount }})</option>
                    </select>
                </label>
                <label class="bk-label">Travel date
                    <select name="travel" class="bk-input" onchange="this.form.submit()">
                        <option value="">Any</option>
                        <option value="soon" @selected(request('travel') === 'soon')>Next 7 days ({{ $upcomingTravelCount }})</option>
                    </select>
                </label>
                <x-ix.owner-filter :staff="$staff" />
            </x-ix.tools>
        @endif

        @if ($enquiries->isEmpty())
            <x-ix.empty :filtered="$filtered" :clear="route('enquiries.index')" title="No enquiries yet">
                <p>Note where a customer wants to go, when, and with whom. You can plan the trip from there.</p>
                @can('create', \App\Models\Enquiry::class)
                    <a href="{{ route('enquiries.create') }}" class="bk-btn is-main">Add the first enquiry</a>
                @endcan
            </x-ix.empty>
        @else
            <div class="ix-grid">
                @foreach ($enquiries as $enquiry)
                    @php
                        $isOpen = in_array($enquiry->status, [\App\Enums\EnquiryStatus::New, \App\Enums\EnquiryStatus::Planning], true);
                        $people = collect([
                            $enquiry->adults ? $enquiry->adults.' '.Str::plural('adult', $enquiry->adults) : null,
                            $enquiry->children ? $enquiry->children.' '.Str::plural('child', $enquiry->children) : null,
                        ])->filter()->join(', ');
                        $facts = [
                            'Travel dates' => $enquiry->travelLabel(),
                            'People' => $people ?: null,
                            'Budget' => $enquiry->budget > 0 ? number_format((float) $enquiry->budget) : null,
                            'Hotel' => $enquiry->hotel_category,
                        ];
                    @endphp
                    <article class="ix-card hue-{{ $enquiry->status->badgeColor() }}">
                        <div class="enq-top">
                            <div>
                                <a href="{{ route('enquiries.show', $enquiry) }}" class="ix-place ix-link">{{ $enquiry->destination }}</a>
                                @if ($enquiry->start_date && $isOpen)
                                    <span class="desk-context">{{ $enquiry->start_date->isToday() ? 'Travels today' : ($enquiry->start_date->isPast() ? 'Travel date has passed' : 'Travels '.$enquiry->start_date->diffForHumans()) }}</span>
                                @else
                                    <span class="desk-context">Asked {{ $enquiry->created_at->diffForHumans() }}</span>
                                @endif
                            </div>
                            <span class="ix-state">{{ $enquiry->status->label() }}</span>
                        </div>
                        <dl class="ix-facts">
                            @foreach ($facts as $label => $value)
                                <div class="ix-fact">
                                    <dt>{{ $label }}</dt>
                                    <dd @class(['is-open' => ! $value && $isOpen])>{{ $value ?? ($isOpen ? 'Still to ask' : 'Not recorded') }}</dd>
                                </div>
                            @endforeach
                        </dl>
                        <div class="ix-card-foot">
                            <div class="ix-who">
                                <x-avatar :name="$enquiry->customer->name" size="sm" />
                                <div><span class="desk-title">{{ $enquiry->customer->name }}</span><x-ix.owned :record="$enquiry" :staff="$staff" /></div>
                            </div>
                            @if ($isOpen || $enquiry->followUps->isNotEmpty())
                                <div class="shrink-0"><x-ix.next :follow-up="$enquiry->followUps->first()" none="No follow-up" :reason="false" /></div>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
            @if ($enquiries->hasPages()) <div class="ix-pages">{{ $enquiries->links() }}</div> @endif
        @endif
    </section>
</div>
@endsection
