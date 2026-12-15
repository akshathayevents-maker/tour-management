@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    @if (auth()->user()->isSuperAdmin())
        <div class="dash">
            <div class="dash-card px-6 py-10 text-center">
                <p class="text-lg font-semibold" style="color: var(--dash-text)">Welcome, {{ auth()->user()->name }}</p>
                <p class="mt-1 text-sm" style="color: var(--dash-text-2)">Platform-wide metrics land here as more companies onboard.</p>
            </div>
        </div>
    @else
        @php
            $followUpTotal = max(1, $overdueCount + $todayCount);
            $weeklyPaymentsTotal = array_sum($paymentsTrend);
            $attentionBookingsCount = $actionDesk['categories']['collect']['count'];
            $nextTrip = $departures['next'];
        @endphp

        <div class="dash">
            @if (auth()->user()->isCompanyAdmin() && blank(auth()->user()->company->phone))
                <x-alert type="warning">
                    Your company has no phone number saved, so customers get no WhatsApp button on their quotation and trip pages.
                    <a href="{{ route('company-settings.edit') }}" class="font-semibold underline whitespace-nowrap">Add it in company settings</a>
                </x-alert>
            @endif

            {{-- ============ SECTION 1 — Welcome & actions ============ --}}
            <div class="dash-hero mb-5">
                <div class="dash-hero-main">
                    <div class="dash-hero-top">
                        <div>
                            <p class="dash-eyebrow">
                                <span class="dash-pulse" style="background: {{ ($overdueCount > 0 || $attentionBookingsCount > 0) ? '#D98262' : '#159B72' }}"></span>
                                {{ now()->format('l, j F Y') }}
                            </p>
                            <h1 class="dash-greeting">
                                {{ now()->hour < 12 ? 'Good morning' : (now()->hour < 17 ? 'Good afternoon' : 'Good evening') }}, {{ explode(' ', auth()->user()->name)[0] }}
                            </h1>
                            <p class="dash-greeting-sub">
                                @if ($overdueCount > 0 || $attentionBookingsCount > 0)
                                    You have
                                    @if ($attentionBookingsCount > 0)<strong>{{ $attentionBookingsCount }} {{ Str::plural('booking', $attentionBookingsCount) }}</strong> awaiting payment @endif
                                    @if ($overdueCount > 0 && $attentionBookingsCount > 0) and @endif
                                    @if ($overdueCount > 0)<strong>{{ $overdueCount }} overdue {{ Str::plural('follow-up', $overdueCount) }}</strong> @endif
                                    that need your attention today.
                                @else
                                    Everything's on track &mdash; no overdue work and no outstanding balances right now.
                                @endif
                            </p>
                        </div>
                    </div>
                    @hasanyrole('company_admin|company_user')
                        <div class="dash-hero-actions">
                            <a href="{{ route('bookings.create') }}" class="dash-btn-primary">
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path d="M10 3a1 1 0 011 1v5h5a1 1 0 110 2h-5v5a1 1 0 11-2 0v-5H4a1 1 0 110-2h5V4a1 1 0 011-1z" /></svg>
                                New booking
                            </a>
                            <a href="{{ route('leads.create') }}" class="dash-btn-ghost">Add lead</a>
                            <a href="{{ route('enquiries.create') }}" class="dash-btn-ghost">Add enquiry</a>
                        </div>
                    @endhasanyrole
                </div>

                <div class="dash-next-trip">
                    <p class="dash-next-trip-label">Next departure</p>
                    @if ($nextTrip)
                        <div class="dash-next-trip-card">
                            <span class="dash-next-trip-countdown">{{ $nextTrip->trip->start_date->diffForHumans(null, true) }}</span>
                            <p class="dash-next-trip-dest">{{ $nextTrip->trip->destination }}</p>
                            <p class="dash-next-trip-meta">
                                {{ $nextTrip->customer->name }} &middot; {{ $nextTrip->trip->start_date->format('d M Y') }}
                            </p>
                            <a href="{{ route('bookings.show', $nextTrip) }}" class="dash-next-trip-link">
                                View booking
                                <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M3 10a.75.75 0 01.75-.75h10.638L10.23 5.29a.75.75 0 111.04-1.08l5.5 5.25a.75.75 0 010 1.08l-5.5 5.25a.75.75 0 11-1.04-1.08l4.158-3.96H3.75A.75.75 0 013 10z" clip-rule="evenodd" /></svg>
                            </a>
                        </div>
                    @else
                        <p class="dash-next-trip-empty">No upcoming departures scheduled yet.</p>
                    @endif
                </div>
            </div>

            {{-- ============ SECTION 2 — Business performance ============
                 Open typographic strip — no bordered stat cards, no icon
                 chips. Numbers carry the hierarchy; hairline dividers
                 separate metrics instead of individual card borders. --}}
            <div class="dash-card dash-metrics-strip mb-5">
                <a href="{{ route('leads.index') }}" class="dash-metric group">
                    <div class="dash-metric-top">
                        <span class="dash-metric-label">New leads</span>
                        <span class="dash-metric-link">View &rarr;</span>
                    </div>
                    <p class="dash-metric-value {{ $newLeadsCount === 0 ? 'is-zero' : '' }}">{{ $newLeadsCount }}</p>
                    <p class="dash-metric-sub">{{ $newLeadsCount > 0 ? 'In the last 7 days' : 'No new leads this week' }}</p>
                    <div class="dash-metric-spark"><x-dash.sparkline :values="$leadsTrend" color="#172342" :height="24" /></div>
                </a>

                <a href="{{ route('enquiries.index') }}" class="dash-metric group">
                    <div class="dash-metric-top">
                        <span class="dash-metric-label">New enquiries</span>
                        <span class="dash-metric-link">View &rarr;</span>
                    </div>
                    <p class="dash-metric-value {{ $newEnquiriesCount === 0 ? 'is-zero' : '' }}">{{ $newEnquiriesCount }}</p>
                    <div class="dash-metric-donut-row">
                        <x-dash.donut
                            :segments="[
                                ['value' => $enquiryStatusBreakdown['new'] ?? 0, 'color' => '#172342'],
                                ['value' => $enquiryStatusBreakdown['planning'] ?? 0, 'color' => '#D98262'],
                                ['value' => $enquiryStatusBreakdown['confirmed'] ?? 0, 'color' => '#159B72'],
                                ['value' => ($enquiryStatusBreakdown['lost'] ?? 0) + ($enquiryStatusBreakdown['cancelled'] ?? 0), 'color' => '#cbd5e1'],
                            ]"
                            :center-value="$newEnquiriesCount"
                            center-label="" />
                        <p class="dash-metric-sub">{{ $enquiryStatusBreakdown['new'] ?? 0 }} new &middot; {{ $enquiryStatusBreakdown['planning'] ?? 0 }} planning &middot; {{ $enquiryStatusBreakdown['confirmed'] ?? 0 }} confirmed</p>
                    </div>
                </a>

                <a href="{{ route('follow-ups.index') }}" class="dash-metric group">
                    <div class="dash-metric-top">
                        <span class="dash-metric-label">Overdue follow-ups</span>
                        <span class="dash-metric-link">View &rarr;</span>
                    </div>
                    <p class="dash-metric-value" style="color: {{ $overdueCount > 0 ? 'var(--dash-danger)' : 'var(--dash-text)' }}">{{ $overdueCount }}</p>
                    <p class="dash-metric-sub" style="color: {{ $overdueCount > 0 ? 'var(--dash-danger)' : 'var(--dash-success)' }}; font-weight: 600;">{{ $overdueCount > 0 ? 'Needs action now' : 'All caught up' }} &middot; {{ $todayCount }} due today</p>
                    <div class="dash-metric-ratio">
                        <div style="width: {{ max(6, round($overdueCount / $followUpTotal * 100)) }}%; background: var(--dash-danger);"></div>
                        <div style="width: {{ max(6, round($todayCount / $followUpTotal * 100)) }}%; background: var(--dash-warning);"></div>
                    </div>
                </a>

                <a href="{{ route('bookings.index') }}" class="dash-metric group">
                    <div class="dash-metric-top">
                        <span class="dash-metric-label">Payments today</span>
                        <span class="dash-metric-link">View &rarr;</span>
                    </div>
                    <p class="dash-metric-value {{ $todayCustomerPaymentTotal == 0 ? 'is-zero' : '' }}">{{ number_format($todayCustomerPaymentTotal, 0) }}</p>
                    <p class="dash-metric-sub">{{ $todayCustomerPaymentTotal > 0 ? 'Received today' : 'None received today' }} &middot; {{ number_format($weeklyPaymentsTotal, 0) }} this week</p>
                    <div class="dash-metric-spark"><x-dash.sparkline :values="$paymentsTrend" color="#159B72" :height="24" /></div>
                </a>
            </div>

            {{-- ============ SECTION 2b — Sales pipeline ============
                 One continuous proportional bar, segmented by stage share —
                 not six disconnected boxes. --}}
            @php
                $pipelineStages = [
                    ['label' => 'New', 'count' => $leadStatusBreakdown['new'] ?? 0, 'href' => route('leads.index', ['status' => 'new']), 'color' => '#9FB1D9'],
                    ['label' => 'Contacted', 'count' => $leadStatusBreakdown['contacted'] ?? 0, 'href' => route('leads.index', ['status' => 'contacted']), 'color' => '#6B82B8'],
                    ['label' => 'Qualified', 'count' => $leadStatusBreakdown['qualified'] ?? 0, 'href' => route('leads.index', ['status' => 'qualified']), 'color' => '#45599A'],
                    ['label' => 'Quotation sent', 'count' => $leadStatusBreakdown['quotation_sent'] ?? 0, 'href' => route('leads.index', ['status' => 'quotation_sent']), 'color' => '#D7B98E'],
                    ['label' => 'Won', 'count' => $leadStatusBreakdown['won'] ?? 0, 'href' => route('leads.index', ['status' => 'won']), 'color' => '#159B72'],
                    ['label' => 'Lost', 'count' => $leadStatusBreakdown['lost'] ?? 0, 'href' => route('leads.index', ['status' => 'lost']), 'color' => '#C7CCD9'],
                ];
                $leadTotal = array_sum($leadStatusBreakdown);
                $leadWon = $leadStatusBreakdown['won'] ?? 0;
                $conversionRate = $leadTotal > 0 ? round($leadWon / $leadTotal * 100) : null;
            @endphp
            <div class="dash-section-head">
                <h3>Sales pipeline</h3>
                <div class="flex items-center gap-3">
                    @if ($conversionRate !== null)
                        <span class="dash-link" style="color: var(--dash-text-3); cursor: default;">{{ $conversionRate }}% won of {{ $leadTotal }} {{ Str::plural('lead', $leadTotal) }}</span>
                    @endif
                    <a href="{{ route('leads.index') }}" class="dash-link">View all leads</a>
                </div>
            </div>
            <div class="dash-card mb-5">
                <div class="dash-funnel">
                    <div class="dash-funnel-labels">
                        @foreach ($pipelineStages as $stage)
                            <a href="{{ $stage['href'] }}" class="dash-funnel-label-col">
                                <p class="dash-funnel-count {{ $stage['count'] === 0 ? 'is-zero' : '' }}">{{ $stage['count'] }}</p>
                                <p class="dash-funnel-label">{{ $stage['label'] }}</p>
                                <p class="dash-funnel-sub">{{ $leadTotal > 0 ? round($stage['count'] / $leadTotal * 100) : 0 }}%</p>
                            </a>
                        @endforeach
                    </div>
                    <div class="dash-funnel-bar">
                        @foreach ($pipelineStages as $stage)
                            @if ($stage['count'] > 0)
                                <div class="dash-funnel-seg" style="width: {{ round($stage['count'] / max(1, $leadTotal) * 100) }}%; background: {{ $stage['color'] }};" title="{{ $stage['label'] }}: {{ $stage['count'] }}"></div>
                            @endif
                        @endforeach
                    </div>
                </div>
            </div>

            @include('dashboard._action_desk')
            @include('dashboard._departures')
            @include('dashboard._workspace')
        </div>
    @endif
@endsection
