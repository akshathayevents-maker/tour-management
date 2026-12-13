@extends('layouts.app')

@section('title', 'Follow-ups')

@section('content')
@inject('ownership', 'App\Services\OwnershipService')
@php
    $staff = $ownership->staff();
    $searching = request()->anyFilled(['q', 'owner']);
    $total = $overdue->total() + $dueToday->total() + $upcoming->total();
    $lanes = [
        ['key' => 'overdue', 'items' => $overdue, 'class' => 'is-late', 'icon' => 'action', 'title' => 'Overdue', 'sub' => 'Longest wait first', 'none' => 'Nothing is overdue.'],
        ['key' => 'today', 'items' => $dueToday, 'class' => 'is-today', 'icon' => 'activity', 'title' => 'Still to do today', 'sub' => now()->format('l, j F'), 'none' => 'Nothing else is due today.'],
        ['key' => 'upcoming', 'items' => $upcoming, 'class' => 'is-later', 'icon' => 'calendar', 'title' => 'Coming up', 'sub' => 'Soonest first', 'none' => 'Nothing is planned after today.'],
    ];
@endphp

<div class="dash bk">
    <x-ix.head title="Follow-ups">
        @if ($searching)
            <strong>{{ number_format($total) }}</strong> {{ $total === 1 ? 'match' : 'matches' }}{{ request()->filled('q') ? ' for “'.request('q').'”' : ' for this person' }}.
        @elseif ($overdue->total() > 0)
            <strong>{{ number_format($overdue->total()) }}</strong> {{ $overdue->total() === 1 ? 'follow-up is' : 'follow-ups are' }} past the time you set.
        @elseif ($dueToday->total() > 0)
            Nothing late. <strong>{{ number_format($dueToday->total()) }}</strong> left for today.
        @else
            You're all caught up for today.
        @endif
    </x-ix.head>

    @if ($total > 0 || $searching)
        <nav class="ix-stages" aria-label="Jump to a group">
            <x-ix.stage label="Overdue" :count="$overdue->total()" hue="red" href="#lane-overdue" />
            <x-ix.stage label="Still to do today" :count="$dueToday->total()" hue="amber" href="#lane-today" />
            <x-ix.stage label="Coming up" :count="$upcoming->total()" hue="blue" href="#lane-upcoming" />
        </nav>

        <section class="dash-panel is-neutral" aria-label="Search follow-ups">
            <x-ix.tools :action="route('follow-ups.index')" placeholder="Person, phone, destination or reason" :filters="['owner']">
                <x-ix.owner-filter :staff="$staff" />
            </x-ix.tools>
        </section>
    @endif

    @if ($total === 0)
        <section class="dash-panel is-neutral">
            <x-ix.empty :filtered="$searching" :clear="route('follow-ups.index')" title="No follow-ups planned">
                <p>Open a lead, customer, enquiry or trip and set when to contact them next. It will show here on the day.</p>
                <a href="{{ route('leads.index') }}" class="bk-btn is-main">Go to leads</a>
            </x-ix.empty>
        </section>
    @else
        @foreach ($lanes as $lane)
            <section class="dash-panel {{ $lane['class'] }}" id="lane-{{ $lane['key'] }}" aria-labelledby="lane-{{ $lane['key'] }}-title">
                <x-dash.panel-head :id="'lane-'.$lane['key'].'-title'" :icon="$lane['icon']"
                    :title="$lane['title'].' ('.number_format($lane['items']->total()).')'" :sub="$lane['sub']">
                    @if ($lane['items']->hasPages())
                        <span class="desk-hint">Showing {{ $lane['items']->firstItem() }} to {{ $lane['items']->lastItem() }}</span>
                    @endif
                </x-dash.panel-head>
                @forelse ($lane['items'] as $followUp)
                    @include('follow_ups._row', ['followUp' => $followUp, 'urgency' => $lane['key']])
                @empty
                    <p class="dash-none">{{ $lane['none'] }}</p>
                @endforelse
                @if ($lane['items']->hasPages()) <div class="ix-pages">{{ $lane['items']->links() }}</div> @endif
            </section>
        @endforeach
    @endif
</div>
@endsection
