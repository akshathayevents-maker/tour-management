@extends('layouts.app')

@section('title', 'Leads')

@section('content')
@inject('ownership', 'App\Services\OwnershipService')
@php
    $staff = $ownership->staff();
    $link = fn (array $query) => route('leads.index', array_filter([...request()->only(['q', 'status', 'follow_up', 'owner']), ...$query]));
    $filtered = request()->anyFilled(['q', 'status', 'follow_up', 'owner']);
@endphp

<div class="dash bk">
    <x-ix.head title="Leads">
        @if ($totalLeads === 0)
            New people asking about a holiday start here.
        @else
            <strong>{{ number_format($openLeads) }}</strong> still open out of {{ number_format($totalLeads) }}.
            @if ($unplannedCount > 0)
                <strong>{{ number_format($unplannedCount) }}</strong> {{ $unplannedCount === 1 ? 'has' : 'have' }} no follow-up planned.
            @endif
        @endif
        <x-slot:actions>
            @can('create', \App\Models\Lead::class)
                <a href="{{ route('leads.create') }}" class="bk-hero-btn is-main">Add lead</a>
            @endcan
        </x-slot:actions>
    </x-ix.head>

    @if ($totalLeads > 0)
        <nav class="ix-stages" aria-label="Filter by stage">
            <x-ix.stage label="All" :count="$totalLeads" hue="navy" :href="$link(['status' => null])" :active="! request()->filled('status')" />
            @foreach ($statuses as $status)
                <x-ix.stage :label="$status->label()" :count="$statusCounts[$status->value] ?? 0"
                            :hue="$status === \App\Enums\LeadStatus::Lost ? 'slate' : $status->badgeColor()"
                            :href="$link(['status' => $status->value])" :active="request('status') === $status->value" />
            @endforeach
        </nav>

        <section class="dash-panel is-action {{ $toContactTotal === 0 ? 'is-clear' : '' }}" aria-labelledby="lead-contact">
            <x-dash.panel-head id="lead-contact" :icon="$toContactTotal === 0 ? 'clear' : 'action'"
                :title="$toContactTotal === 0 ? 'Nobody is waiting for a call' : 'Contact today ('.number_format($toContactTotal).')'"
                :sub="$toContactTotal === 0 ? 'No lead follow-ups are due today or late.' : 'Longest wait first'">
                @if ($toContactTotal > $toContact->count())
                    <a href="{{ route('follow-ups.index') }}" class="dash-link">Showing {{ $toContact->count() }} of {{ number_format($toContactTotal) }}</a>
                @endif
            </x-dash.panel-head>
            @if ($toContact->isNotEmpty())
                <ul class="desk-list">
                    @foreach ($toContact as $followUp)
                        @php $lead = $followUp->followupable; @endphp
                        <li class="desk-row is-plain relative {{ $followUp->isOverdue() ? 'is-late' : 'is-soon' }}">
                            <span><span class="ix-tag {{ $followUp->isOverdue() ? 'hue-red' : 'hue-amber' }}">{{ $followUp->isOverdue() ? 'Late' : 'Today' }}</span></span>
                            <span class="desk-main">
                                <a href="{{ route('leads.show', $lead) }}" class="desk-title ix-link">{{ $lead->name }}</a>
                                <span class="desk-context">{{ collect([$followUp->reason, $lead->destination])->filter()->join(' · ') ?: 'No reason noted' }}</span>
                            </span>
                            <span class="desk-when desk-relative">{{ $followUp->due_at->diffForHumans() }}</span>
                            <a href="tel:{{ preg_replace('/[^\d+]/', '', $lead->phone) }}" class="bk-btn is-small ix-above">Call {{ $lead->phone }}</a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    <section class="dash-panel is-bookings" aria-labelledby="lead-list" style="--cols: minmax(0, 1.25fr) minmax(0, 1.4fr) minmax(0, 1.1fr) 7rem 8.5rem">
        <x-dash.panel-head id="lead-list" icon="opportunities" title="{{ $filtered ? 'Matching leads' : 'All leads' }}"
            :sub="$leads->total() > 0 ? 'Showing '.$leads->firstItem().' to '.$leads->lastItem().' of '.number_format($leads->total()).', newest first' : null" />

        @if ($totalLeads > 0)
            <x-ix.tools :action="route('leads.index')" placeholder="Name, phone or destination" :keep="['status']" :filters="['follow_up', 'owner']">
                <label class="bk-label">Follow-up
                    <select name="follow_up" class="bk-input" onchange="this.form.submit()">
                        <option value="">Any</option>
                        <option value="overdue" @selected(request('follow_up') === 'overdue')>Late ({{ $overdueCount }})</option>
                        <option value="none" @selected(request('follow_up') === 'none')>None planned ({{ $unplannedCount }})</option>
                    </select>
                </label>
                <x-ix.owner-filter :staff="$staff" />
            </x-ix.tools>
        @endif

        @if ($leads->isEmpty())
            <x-ix.empty :filtered="$filtered" :clear="route('leads.index')" title="No leads yet">
                <p>Add someone as soon as they message, call or walk in, so nobody is forgotten.</p>
                @can('create', \App\Models\Lead::class)
                    <a href="{{ route('leads.create') }}" class="bk-btn is-main">Add your first lead</a>
                @endcan
            </x-ix.empty>
        @else
            <div class="ix-cols" aria-hidden="true"><span>Person</span><span>Wants to go</span><span>Next contact</span><span>Came from</span><span>Stage</span></div>
            @foreach ($leads as $lead)
                @php
                    $isOpen = ! in_array($lead->status, [\App\Enums\LeadStatus::Won, \App\Enums\LeadStatus::Lost], true);
                    $wants = collect([
                        $lead->travel_month?->format('M Y'),
                        $lead->travellers_count ? $lead->travellers_count.' '.Str::plural('person', $lead->travellers_count) : null,
                        $lead->budget > 0 ? 'Budget '.number_format((float) $lead->budget) : null,
                    ])->filter();
                @endphp
                <article class="ix-row">
                    <div class="ix-who is-first">
                        <x-avatar :name="$lead->name" />
                        <div>
                            <a href="{{ route('leads.show', $lead) }}" class="desk-title ix-link">{{ $lead->name }}</a>
                            <span class="desk-context">{{ $lead->phone }}</span>
                        </div>
                    </div>
                    <div class="ix-cell is-full" data-label="Wants to go">
                        <span class="ix-place {{ $lead->destination ? '' : 'is-unset' }}">{{ $lead->destination ?: 'Destination not decided' }}</span>
                        <span class="desk-context">{{ $wants->join(' · ') ?: 'Added '.$lead->created_at->diffForHumans() }}</span>
                    </div>
                    <div class="ix-cell" data-label="Next contact">
                        @if ($isOpen || $lead->followUps->isNotEmpty())
                            <x-ix.next :follow-up="$lead->followUps->first()" />
                        @else
                            <span class="desk-context">Closed</span>
                        @endif
                    </div>
                    <div class="ix-cell desk-relative" data-label="Came from">{{ $lead->source->label() }}</div>
                    <div class="is-corner">
                        <span class="ix-tag hue-{{ $lead->status->badgeColor() }}">{{ $lead->status->label() }}</span>
                        <x-ix.owned :record="$lead" :staff="$staff" />
                    </div>
                </article>
            @endforeach
            @if ($leads->hasPages()) <div class="ix-pages">{{ $leads->links() }}</div> @endif
        @endif
    </section>
</div>
@endsection
