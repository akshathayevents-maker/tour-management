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
            $attentionItems = $overdueFollowUps->map(fn ($f) => ['followUp' => $f, 'overdue' => true])
                ->concat($todayFollowUps->map(fn ($f) => ['followUp' => $f, 'overdue' => false]));

            // $overdueCount / $todayCount come from the controller as true,
            // unlimited counts — never recompute them from the capped
            // $overdueFollowUps/$todayFollowUps collections here.
            $followUpTotal = max(1, $overdueCount + $todayCount);
            $attentionShown = $overdueFollowUps->count() + $todayFollowUps->count();
            $attentionTotal = $overdueCount + $todayCount;
            $weeklyPaymentsTotal = array_sum($paymentsTrend);
            $attentionBookingsCount = $bookingsNeedingAttention->count();

            $pipeline = $recentLeads->map(fn ($l) => ['type' => 'lead', 'record' => $l, 'at' => $l->created_at])
                ->concat($recentEnquiries->map(fn ($e) => ['type' => 'enquiry', 'record' => $e, 'at' => $e->created_at]))
                ->sortByDesc('at')->take(6);

            // Drawn from the already-loaded $recentBookings window — no
            // extra query. Only a travel-motif highlight, not a metric,
            // so it's fine that it's not an exhaustive "next departure".
            $nextTrip = $recentBookings
                ->filter(fn ($b) => $b->trip?->start_date && $b->trip->start_date->isFuture())
                ->sortBy(fn ($b) => $b->trip->start_date)
                ->first();

            $opsHasIssues = $bookingsNeedingAttention->isNotEmpty()
                || $unconfirmedSupplierItems->isNotEmpty()
                || $supplierPaymentsNeedingAttention->isNotEmpty();
        @endphp

        <div class="dash">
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
                        <p class="dash-next-trip-dest">{{ $nextTrip->trip->destination }}</p>
                        <p class="dash-next-trip-meta">
                            {{ $nextTrip->customer->name }} &middot; {{ $nextTrip->trip->start_date->format('d M Y') }}
                            ({{ $nextTrip->trip->start_date->diffForHumans(null, true) }})
                        </p>
                        <a href="{{ route('bookings.show', $nextTrip) }}" class="dash-next-trip-link">
                            View booking &rarr;
                        </a>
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

            {{-- ============ SECTION 3 — Operational workspace ============
                 Two distinct columns: real exceptions on the left (nothing
                 renders here unless there's something to act on), what's
                 running normally as a compact inline checklist on the
                 right — never a parallel card per healthy area. --}}
            <div class="dash-section-head">
                <h3>Operations</h3>
            </div>
            <div class="dash-ops-workspace mb-5">
                <div>
                    @if (! $opsHasIssues)
                        <div class="dash-card dash-all-clear">
                            <span class="dash-all-clear-icon">
                                <svg class="h-3.5 w-3.5" style="color: var(--dash-success)" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" /></svg>
                            </span>
                            No bookings, suppliers or payables need attention right now.
                        </div>
                    @else
                        <div class="dash-card dash-ops-panel">
                            @if ($bookingsNeedingAttention->isNotEmpty())
                                <div class="dash-ops-group">
                                    <div class="dash-ops-group-head">
                                        <span class="dash-ops-dot" style="background: var(--dash-warning)"></span>
                                        <span class="dash-ops-group-title">Bookings awaiting payment</span>
                                        <span class="dash-ops-badge" style="color: var(--dash-warning); background: rgba(217,130,98,.12)">{{ number_format($bookingsNeedingAttention->sum(fn ($b) => $b->amountRemaining()), 0) }}</span>
                                    </div>
                                    @foreach ($bookingsNeedingAttention->take(3) as $booking)
                                        <a href="{{ route('bookings.show', $booking) }}" class="dash-ops-group-row">
                                            <div class="min-w-0 flex-1">
                                                <p class="dash-ops-row-name">{{ $booking->customer->name }}</p>
                                                <p class="dash-ops-row-meta">{{ $booking->trip->destination }}</p>
                                            </div>
                                            <p class="dash-ops-row-amount">{{ number_format($booking->amountRemaining(), 0) }}</p>
                                        </a>
                                    @endforeach
                                    <a href="{{ route('bookings.index') }}" class="dash-ops-action" style="border-top: none; margin-top: 0.3rem;">Review bookings &rarr;</a>
                                </div>
                            @endif

                            @if ($unconfirmedSupplierItems->isNotEmpty())
                                <div class="dash-ops-group">
                                    <div class="dash-ops-group-head">
                                        <span class="dash-ops-dot" style="background: var(--dash-supplier)"></span>
                                        <span class="dash-ops-group-title">Unconfirmed supplier items</span>
                                        <span class="dash-ops-badge" style="color: var(--dash-supplier); background: rgba(184,121,63,.12)">{{ $unconfirmedSupplierItems->count() }}</span>
                                    </div>
                                    @foreach ($unconfirmedSupplierItems->take(3) as $item)
                                        <a href="{{ route('bookings.show', $item->booking) }}" class="dash-ops-group-row">
                                            <div class="min-w-0 flex-1">
                                                <p class="dash-ops-row-name">{{ $item->description }}</p>
                                                <p class="dash-ops-row-meta">{{ $item->supplier?->name ?? $item->supplier_name_snapshot ?? 'No supplier' }}</p>
                                            </div>
                                            <x-status-badge :color="$item->status->badgeColor()" :label="$item->status->label()" />
                                        </a>
                                    @endforeach
                                    <a href="{{ route('bookings.index') }}" class="dash-ops-action" style="border-top: none; margin-top: 0.3rem;">Review items &rarr;</a>
                                </div>
                            @endif

                            @if ($supplierPaymentsNeedingAttention->isNotEmpty())
                                <div class="dash-ops-group">
                                    <div class="dash-ops-group-head">
                                        <span class="dash-ops-dot" style="background: var(--dash-overdue)"></span>
                                        <span class="dash-ops-group-title">Supplier payments due</span>
                                        <span class="dash-ops-badge" style="color: var(--dash-overdue); background: rgba(192,82,58,.12)">{{ number_format($supplierPaymentsNeedingAttention->sum(fn ($i) => $i->amountPayable()), 0) }}</span>
                                    </div>
                                    @foreach ($supplierPaymentsNeedingAttention->take(3) as $item)
                                        <a href="{{ route('bookings.show', $item->booking) }}" class="dash-ops-group-row">
                                            <div class="min-w-0 flex-1">
                                                <p class="dash-ops-row-name">{{ $item->supplier?->name ?? $item->supplier_name_snapshot ?? 'No supplier' }}</p>
                                                <p class="dash-ops-row-meta">{{ $item->booking->trip->destination }}</p>
                                            </div>
                                            <p class="dash-ops-row-amount" style="color: var(--dash-overdue)">{{ number_format($item->amountPayable(), 0) }}</p>
                                        </a>
                                    @endforeach
                                    <a href="{{ route('bookings.index') }}" class="dash-ops-action" style="border-top: none; margin-top: 0.3rem;">Review payables &rarr;</a>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>

                <div>
                    <p class="dash-metric-label mb-2">Running normally</p>
                    <ul class="dash-healthy-list">
                        <li class="dash-healthy-item">
                            <span class="dash-healthy-dot"><svg class="h-2.5 w-2.5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" /></svg></span>
                            {{ number_format($todayCustomerPaymentTotal, 0) }} collected today
                        </li>
                        @if ($bookingsNeedingAttention->isEmpty())
                            <li class="dash-healthy-item"><span class="dash-healthy-dot"><svg class="h-2.5 w-2.5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" /></svg></span>No outstanding booking balances</li>
                        @endif
                        @if ($unconfirmedSupplierItems->isEmpty())
                            <li class="dash-healthy-item"><span class="dash-healthy-dot"><svg class="h-2.5 w-2.5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" /></svg></span>All supplier items confirmed</li>
                        @endif
                        @if ($supplierPaymentsNeedingAttention->isEmpty())
                            <li class="dash-healthy-item"><span class="dash-healthy-dot"><svg class="h-2.5 w-2.5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" /></svg></span>No supplier payments due</li>
                        @endif
                    </ul>
                </div>
            </div>

            {{-- ============ SECTION 4 — Priority workspace ============ --}}
            <div class="dash-priority-grid mb-5">
                {{-- Needs attention today (primary, ~62%) --}}
                <div>
                    <div class="dash-section-head">
                        <h3>Needs attention today{{ $attentionTotal > 0 ? ' ('.$attentionTotal.')' : '' }}</h3>
                        <a href="{{ route('follow-ups.index') }}" class="dash-link">View all</a>
                    </div>
                    <div class="dash-card overflow-hidden">
                        <div class="dash-scroll-list">
                        @forelse ($attentionItems as $entry)
                            @php $followUp = $entry['followUp']; @endphp
                            <a href="{{ $followUp->subjectUrl() }}" class="dash-row dash-attn-row">
                                <span class="dash-attn-icon" style="background: {{ $entry['overdue'] ? 'rgba(220,38,38,.1)' : 'rgba(217,119,6,.1)' }}; color: {{ $entry['overdue'] ? 'var(--dash-danger)' : 'var(--dash-warning)' }}">
                                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm.75-13a.75.75 0 00-1.5 0v4.638c0 .225.12.433.315.546l3.25 1.875a.75.75 0 00.75-1.3L10.75 9.06V5z" clip-rule="evenodd" /></svg>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="dash-attn-name">{{ $followUp->subjectLabel() }}</p>
                                    <p class="dash-attn-meta" style="color: {{ $entry['overdue'] ? 'var(--dash-danger)' : 'var(--dash-text-2)' }}">
                                        <span class="font-semibold">{{ $entry['overdue'] ? 'Overdue' : 'Due today' }}</span> &middot; {{ $followUp->due_at->format('g:i A') }}
                                        @if ($followUp->reason) &middot; {{ $followUp->reason }} @endif
                                    </p>
                                </div>
                                <span class="dash-attn-cta">Open</span>
                            </a>
                        @empty
                            <div class="dash-empty-compact">
                                <span class="dash-empty-icon">
                                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" /></svg>
                                </span>
                                <div>
                                    <p class="dash-empty-title">You're all caught up</p>
                                    <p class="dash-empty-sub">No urgent follow-ups need your attention today.</p>
                                </div>
                            </div>
                        @endforelse
                        </div>
                        @if ($attentionTotal > $attentionShown)
                            <a href="{{ route('follow-ups.index') }}" class="dash-more-row">
                                +{{ $attentionTotal - $attentionShown }} more {{ Str::plural('follow-up', $attentionTotal - $attentionShown) }} &middot; View all
                            </a>
                        @endif
                    </div>
                </div>

                {{-- Recent activity (secondary, ~38%) — compact timeline --}}
                <div>
                    <div class="dash-section-head">
                        <h3>Recent activity</h3>
                        @if ($totalActivityCount > 0)
                            <a href="{{ route('activity.index') }}" class="dash-link">{{ $recentActivity->count() }} of {{ $totalActivityCount }} &middot; View all</a>
                        @endif
                    </div>
                    <div class="dash-card dash-timeline-card">
                        <div class="dash-scroll-list">
                        @forelse ($recentActivity as $event)
                            <div class="dash-timeline-row">
                                <div class="dash-timeline-rail">
                                    <span class="dash-timeline-dot"></span>
                                    <span class="dash-timeline-line"></span>
                                </div>
                                <div class="min-w-0 flex-1 pb-3">
                                    <p class="dash-timeline-text">
                                        <span class="font-semibold" style="color: var(--dash-text)">{{ $event->causer?->name ?? 'System' }}</span>
                                        <span style="color: var(--dash-text-2)">{{ $event->description }}</span>
                                    </p>
                                    <p class="dash-timeline-time">{{ $event->created_at->diffForHumans() }}</p>
                                </div>
                            </div>
                        @empty
                            <div class="dash-empty-compact">
                                <span class="dash-empty-icon dash-empty-icon-muted">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2" /><circle cx="12" cy="12" r="9" /></svg>
                                </span>
                                <div>
                                    <p class="dash-empty-title">No recent activity</p>
                                    <p class="dash-empty-sub">New leads, enquiries and bookings will appear here.</p>
                                </div>
                            </div>
                        @endforelse
                        </div>
                    </div>
                </div>
            </div>

            {{-- ============ SECTION 5 — Business pipeline ============ --}}
            <div class="dash-pipeline-grid">
                {{-- Recent bookings (left, wider) --}}
                <div>
                    <div class="dash-section-head">
                        <h3>Recent bookings</h3>
                        <a href="{{ route('bookings.index') }}" class="dash-link">View all</a>
                    </div>
                    <div class="dash-card overflow-hidden">
                        @forelse ($recentBookings as $booking)
                            <a href="{{ route('bookings.show', $booking) }}" class="dash-row dash-booking-row">
                                <div class="dash-booking-ref">#{{ $booking->id }}</div>
                                <div class="min-w-0 flex-1">
                                    <p class="dash-booking-name">{{ $booking->customer->name }}</p>
                                    <p class="dash-booking-meta">
                                        {{ $booking->trip->destination }}
                                        @if ($booking->trip->start_date) &middot; {{ $booking->trip->start_date->format('d M Y') }} @endif
                                    </p>
                                </div>
                                <x-status-badge :color="$booking->status->badgeColor()" :label="$booking->status->label()" />
                                <div class="dash-booking-amount">
                                    @if ($booking->amountRemaining() > 0)
                                        <p class="dash-booking-due">{{ number_format($booking->amountRemaining(), 2) }}</p>
                                        <p class="dash-booking-due-label">due</p>
                                    @else
                                        <p class="dash-booking-paid">Paid in full</p>
                                    @endif
                                </div>
                            </a>
                        @empty
                            <div class="dash-empty-compact">
                                <span class="dash-empty-icon dash-empty-icon-muted">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2" /><circle cx="12" cy="12" r="9" /></svg>
                                </span>
                                <div>
                                    <p class="dash-empty-title">No bookings yet</p>
                                    <p class="dash-empty-sub">Confirmed bookings will appear here.</p>
                                </div>
                            </div>
                        @endforelse
                    </div>
                </div>

                {{-- Recent leads & enquiries (right) --}}
                <div>
                    <div class="dash-section-head">
                        <h3>Recent leads &amp; enquiries</h3>
                        <a href="{{ route('leads.index') }}" class="dash-link">View all</a>
                    </div>
                    <div class="dash-card overflow-hidden">
                        @forelse ($pipeline as $entry)
                            @php
                                $record = $entry['record'];
                                $name = $entry['type'] === 'lead' ? $record->name : $record->customer->name;
                                $destination = $record->destination;
                                $url = $entry['type'] === 'lead' ? route('leads.show', $record) : route('enquiries.show', $record);
                            @endphp
                            <a href="{{ $url }}" class="dash-row dash-pipeline-row">
                                <x-avatar :name="$name" size="sm" />
                                <div class="min-w-0 flex-1">
                                    <p class="dash-pipeline-name">{{ $name }}</p>
                                    <p class="dash-pipeline-meta">
                                        <span class="dash-pipeline-type">{{ $entry['type'] === 'lead' ? 'Lead' : 'Enquiry' }}</span>
                                        @if($destination) &middot; {{ $destination }} @endif
                                        &middot; {{ $entry['at']->format('d M') }}
                                    </p>
                                </div>
                                <x-status-badge :color="$record->status->badgeColor()" :label="$record->status->label()" />
                            </a>
                        @empty
                            <div class="dash-empty-compact">
                                <div>
                                    <p class="dash-empty-title">No leads or enquiries yet</p>
                                </div>
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    @endif
@endsection
