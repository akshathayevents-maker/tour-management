@extends('layouts.app')

@section('title', $customer->name)

@section('content')
    @php
        $destinationsVisited = $trips->filter(fn ($t) => $t->status === \App\Enums\TripStatus::Completed)->pluck('destination')->unique()->values();
        $upcomingDestinations = $trips->filter(fn ($t) => $t->status !== \App\Enums\TripStatus::Cancelled && $t->start_date && $t->start_date->isFuture())->pluck('destination')->unique()->values();
        $pendingFollowUpsCount = $followUps->where('status', \App\Enums\FollowUpStatus::Pending)->count();

        $overdueFollowUps = $followUps->filter(fn ($f) => $f->isOverdue());
        $upcomingFollowUps = $followUps->where('status', \App\Enums\FollowUpStatus::Pending)->reject(fn ($f) => $f->isOverdue());
        $decidedFollowUps = $followUps->whereIn('status', [\App\Enums\FollowUpStatus::Completed, \App\Enums\FollowUpStatus::Cancelled]);
    @endphp

    <a href="{{ route('customers.index') }}" class="inline-flex items-center gap-1.5 text-xs mb-3" style="color: #718096;">
        <svg class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M12.79 5.23a.75.75 0 01-.02 1.06L8.832 10l3.938 3.71a.75.75 0 11-1.04 1.08l-4.5-4.25a.75.75 0 010-1.08l4.5-4.25a.75.75 0 011.06.02z" clip-rule="evenodd" /></svg>
        Customers
    </a>

    {{-- Profile header --}}
    <div class="relative overflow-hidden rounded-2xl mb-5" style="background: #FFFFFF; border: 1px solid #E7E2D6; box-shadow: 0 1px 2px rgba(15,23,42,.04);">
        <div class="absolute -top-16 -right-12 h-48 w-48 rounded-full opacity-[0.05] blur-3xl" style="background: radial-gradient(circle, #D98262, transparent 70%);"></div>

        <div class="relative px-6 py-6 sm:px-8">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="flex items-start gap-3">
                    <x-avatar :name="$customer->name" size="lg" class="ring-2 ring-slate-100 !bg-brand-50 !text-brand-600 shrink-0" />
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="text-2xl sm:text-[26px] font-semibold tracking-tight" style="color: #172342;">{{ $customer->name }}</h1>
                            <span class="text-xs font-medium" style="color: #94A3B8;">#{{ $customer->id }}</span>
                            @if ($upcomingTrip)
                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold" style="background: rgba(21,155,114,.1); color: #16A36A;">Travelling soon</span>
                            @elseif ($outstandingBalance > 0)
                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold" style="background: rgba(217,130,98,.12); color: #D99A28;">Balance due</span>
                            @endif
                        </div>
                        <p class="mt-1 text-sm" style="color: #718096;">
                            {{ $customer->phone }}
                            @if ($customer->email) &middot; {{ $customer->email }} @endif
                            @if ($customer->city || $customer->country) &middot; {{ collect([$customer->city, $customer->country])->filter()->join(', ') }} @endif
                        </p>
                        <p class="mt-0.5 text-xs" style="color: #94A3B8;">Customer since {{ $customer->created_at->format('d M Y') }}</p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('bookings.create', ['customer_id' => $customer->id]) }}" class="inline-flex items-center rounded-lg px-3.5 py-2 text-xs font-semibold" style="background: #D98262; color: #ffffff;">New booking</a>
                    <a href="{{ route('enquiries.create', ['customer_id' => $customer->id]) }}" class="inline-flex items-center rounded-lg px-3.5 py-2 text-xs font-semibold" style="background: rgba(23,35,66,.06); color: #172342;">New enquiry</a>
                    <a href="{{ route('customers.edit', $customer) }}" class="inline-flex items-center rounded-lg px-3.5 py-2 text-xs font-semibold" style="background: rgba(23,35,66,.06); color: #172342;">Edit</a>
                </div>
            </div>
        </div>

        {{-- Overview — open typographic strip, not boxed stat cards --}}
        <div class="relative grid grid-cols-2 sm:grid-cols-4" style="border-top: 1px solid #E7E2D6;">
            <div class="px-6 py-4 sm:px-8" style="border-right: 1px solid #E7E2D6;">
                <p class="text-[11px] font-medium uppercase tracking-wide" style="color: #94A3B8;">Enquiries</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums" style="color: #172342;">{{ $customer->enquiries->count() }}</p>
            </div>
            <div class="px-6 py-4 sm:px-8 sm:border-r" style="border-right: 1px solid #E7E2D6;">
                <p class="text-[11px] font-medium uppercase tracking-wide" style="color: #94A3B8;">Trips</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums" style="color: #172342;">{{ $trips->count() }}</p>
                <p class="text-xs mt-0.5" style="color: #94A3B8;">{{ $trips->where('status', \App\Enums\TripStatus::Completed)->count() }} completed</p>
            </div>
            <div class="px-6 py-4 sm:px-8" style="border-right: 1px solid #E7E2D6;">
                <p class="text-[11px] font-medium uppercase tracking-wide" style="color: #94A3B8;">Lifetime value</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums" style="color: #172342;">{{ number_format($totalBookingValue, 0) }}</p>
            </div>
            <div class="px-6 py-4 sm:px-8">
                <p class="text-[11px] font-medium uppercase tracking-wide" style="color: #94A3B8;">Outstanding</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums" style="color: {{ $outstandingBalance > 0 ? '#D99A28' : '#172342' }};">{{ number_format($outstandingBalance, 0) }}</p>
                <p class="text-xs mt-0.5" style="color: #94A3B8;">{{ number_format($totalCollected, 0) }} collected</p>
            </div>
        </div>
    </div>

    <x-owner-bar :record="$customer" type="customer" class="mb-6" />

    {{-- Section navigation — live counts so each tab says what's inside before you click --}}
    <nav class="mb-5 flex items-center gap-1 overflow-x-auto rounded-xl bg-white p-1.5" style="border: 1px solid #E7E2D6;">
        @foreach ([
            'journeys' => ['Journeys', $trips->count()],
            'enquiries' => ['Enquiries', $customer->enquiries->count()],
            'quotations' => ['Quotations', $quotations->count()],
            'payments' => ['Payments', $customerPayments->count()],
            'followups' => ['Follow-ups', $pendingFollowUpsCount],
            'activity' => ['Activity', $activities->count()],
        ] as $anchor => $meta)
            <a href="#{{ $anchor }}" class="shrink-0 flex items-center gap-1.5 rounded-lg px-3.5 py-2 text-[13px] font-semibold" style="color: #172342;">
                {{ $meta[0] }}
                @if ($meta[1] !== null)
                    <span class="tabular-nums" style="opacity: .55;">{{ $meta[1] }}</span>
                @endif
            </a>
        @endforeach
    </nav>

    <div class="space-y-6">
        {{-- Journeys (Trips & Bookings) — the most visual section --}}
        <section id="journeys">
            <div class="flex items-baseline justify-between mb-3">
                <h2 class="text-sm font-semibold" style="color: #172342;">Journeys</h2>
                <p class="text-xs" style="color: #94A3B8;">{{ $trips->count() }} {{ Str::plural('trip', $trips->count()) }} &middot; places visited: {{ $destinationsVisited->isNotEmpty() ? $destinationsVisited->join(', ') : '—' }}</p>
            </div>

            @forelse ($trips as $trip)
                @php
                    $tripBookings = $bookings->where('trip_id', $trip->id);
                    $duration = $trip->start_date && $trip->end_date ? $trip->start_date->diffInDays($trip->end_date) + 1 : null;
                @endphp
                <div class="relative overflow-hidden rounded-2xl bg-white mb-3" style="border: 1px solid #E7E2D6;">
                    <div class="flex items-stretch">
                        <div class="w-1.5 shrink-0" style="background: {{ $trip->status === \App\Enums\TripStatus::Completed ? '#16A36A' : ($trip->status === \App\Enums\TripStatus::Cancelled ? '#94A3B8' : '#D98262') }};"></div>
                        <div class="flex-1 px-5 py-4">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <a href="{{ route('trips.show', $trip) }}" class="text-lg font-semibold hover:underline" style="color: #172342;">{{ $trip->destination }}</a>
                                    <p class="text-xs mt-1" style="color: #718096;">
                                        @if ($trip->start_date)
                                            {{ $trip->start_date->format('d M Y') }}
                                            @if ($trip->end_date) &rarr; {{ $trip->end_date->format('d M Y') }} &middot; {{ $duration }} {{ Str::plural('day', $duration) }} @endif
                                        @else
                                            Dates not set
                                        @endif
                                        @if ($trip->travellers_count) &middot; {{ $trip->travellers_count }} {{ Str::plural('traveller', $trip->travellers_count) }} @endif
                                    </p>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    @if ($trip->itinerary)
                                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold" style="background: rgba(21,155,114,.1); color: #16A36A;">Itinerary ready</span>
                                    @endif
                                    <x-status-badge :color="$trip->status->badgeColor()" :label="$trip->status->label()" />
                                </div>
                            </div>

                            @if ($tripBookings->isNotEmpty())
                                <div class="mt-3 space-y-1.5">
                                    @foreach ($tripBookings as $booking)
                                        <a href="{{ route('bookings.show', $booking) }}" class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-xs hover:opacity-80" style="background: #F8F7F3;">
                                            <span class="font-semibold" style="color: #172342;">Booking #{{ $booking->id }}</span>
                                            <x-status-badge :color="$booking->status->badgeColor()" :label="$booking->status->label()" />
                                            <span class="font-semibold" style="color: {{ $booking->amountRemaining() > 0 ? '#D99A28' : '#16A36A' }};">
                                                {{ $booking->amountRemaining() > 0 ? number_format($booking->amountRemaining(), 0).' due' : 'Paid in full' }}
                                            </span>
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="rounded-2xl bg-white p-6 text-center" style="border: 1px dashed #E7E2D6;">
                    <p class="text-sm" style="color: #94A3B8;">No trips recorded yet.</p>
                </div>
            @endforelse
        </section>

        {{-- Enquiries — travel opportunity cards --}}
        <section id="enquiries">
            <h2 class="text-sm font-semibold mb-3" style="color: #172342;">Enquiries</h2>
            @if ($customer->enquiries->isNotEmpty())
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    @foreach ($customer->enquiries as $enquiry)
                        <a href="{{ route('enquiries.show', $enquiry) }}" class="block rounded-2xl p-4 hover:border-accent-300 transition-colors" style="background: #F8F7F3; border: 1px solid #E7E2D6;">
                            <div class="flex items-center justify-between gap-2 mb-1.5">
                                <x-status-badge :color="$enquiry->status->badgeColor()" :label="$enquiry->status->label()" />
                                @if ($tripByEnquiryId->has($enquiry->id))
                                    <span class="text-[11px] font-semibold" style="color: #16A36A;">Converted to trip</span>
                                @endif
                            </div>
                            <p class="text-base font-semibold" style="color: #172342;">{{ $enquiry->destination }}</p>
                            <p class="text-xs mt-1" style="color: #718096;">
                                Raised {{ $enquiry->created_at->format('d M Y') }}
                                @if ($enquiry->travelLabel()) &middot; Travel {{ $enquiry->travelLabel() }} @endif
                            </p>
                            @if ($enquiry->adults || $enquiry->children)
                                <p class="text-xs mt-0.5" style="color: #718096;">{{ $enquiry->adults ?? 0 }} adults, {{ $enquiry->children ?? 0 }} children</p>
                            @endif
                        </a>
                    @endforeach
                </div>
            @else
                <div class="rounded-2xl bg-white p-6 text-center" style="border: 1px dashed #E7E2D6;">
                    <p class="text-sm" style="color: #94A3B8;">No enquiries yet.</p>
                </div>
            @endif
        </section>

        {{-- Quotations — document-style proposals --}}
        <section id="quotations">
            <h2 class="text-sm font-semibold mb-3" style="color: #172342;">Quotations</h2>
            @forelse ($quotations as $quotation)
                <div class="rounded-2xl bg-white mb-3 overflow-hidden" style="border: 1px solid #E7E2D6;">
                    <div class="flex items-center justify-between gap-3 px-5 py-3" style="background: #172342;">
                        <p class="text-xs font-semibold tracking-wide text-white">QUOTATION &middot; {{ $quotation->trip->destination }}</p>
                        <p class="text-xs font-medium" style="color: #D7B98E;">Q-{{ str_pad($quotation->id, 4, '0', STR_PAD_LEFT) }}</p>
                    </div>
                    <div class="divide-y" style="border-color: #F3EEE2;">
                        @foreach ($quotation->versions as $version)
                            <a href="{{ route('quotation-versions.show', $version) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-[#F8F7F3]">
                                <div>
                                    <p class="text-sm font-semibold" style="color: #172342;">Version {{ $version->version_number }}</p>
                                    <p class="text-xs mt-0.5" style="color: #94A3B8;">
                                        Created {{ $version->created_at->format('d M Y') }}
                                        @if ($version->sent_at) &middot; Sent {{ $version->sent_at->format('d M Y') }} @endif
                                        @if ($version->valid_until) &middot; Valid until {{ $version->valid_until->format('d M Y') }} @endif
                                    </p>
                                </div>
                                <div class="text-right shrink-0">
                                    <p class="text-lg font-semibold tabular-nums" style="color: #172342;">{{ number_format($version->totalSellPrice(), 0) }}</p>
                                    <x-status-badge :color="$version->status->badgeColor()" :label="$version->status->label()" />
                                </div>
                            </a>
                        @endforeach
                    </div>
                </div>
            @empty
                <div class="rounded-2xl bg-white p-6 text-center" style="border: 1px dashed #E7E2D6;">
                    <p class="text-sm" style="color: #94A3B8;">No quotations yet.</p>
                </div>
            @endforelse
        </section>

        {{-- Payments — financial ledger --}}
        <section id="payments">
            <h2 class="text-sm font-semibold mb-3" style="color: #172342;">Payments</h2>
            <div class="grid grid-cols-3 rounded-2xl bg-white mb-3 overflow-hidden" style="border: 1px solid #E7E2D6;">
                <div class="px-5 py-4" style="border-right: 1px solid #E7E2D6;">
                    <p class="text-[11px] font-medium uppercase tracking-wide" style="color: #94A3B8;">Booking value</p>
                    <p class="mt-1 text-xl font-semibold tabular-nums" style="color: #172342;">{{ number_format($totalBookingValue, 0) }}</p>
                </div>
                <div class="px-5 py-4" style="border-right: 1px solid #E7E2D6;">
                    <p class="text-[11px] font-medium uppercase tracking-wide" style="color: #94A3B8;">Collected</p>
                    <p class="mt-1 text-xl font-semibold tabular-nums" style="color: #16A36A;">{{ number_format($totalCollected, 0) }}</p>
                    <p class="text-xs mt-0.5" style="color: #94A3B8;">{{ $customerPayments->reject(fn ($p) => $p->isVoided())->count() }} {{ Str::plural('payment', $customerPayments->count()) }}</p>
                </div>
                <div class="px-5 py-4">
                    <p class="text-[11px] font-medium uppercase tracking-wide" style="color: #94A3B8;">Outstanding</p>
                    <p class="mt-1 text-xl font-semibold tabular-nums" style="color: {{ $outstandingBalance > 0 ? '#D99A28' : '#172342' }};">{{ number_format($outstandingBalance, 0) }}</p>
                </div>
            </div>

            <div class="rounded-2xl bg-white overflow-hidden" style="border: 1px solid #E7E2D6;">
                {{-- Desktop: ledger table --}}
                <table class="w-full text-sm hidden sm:table">
                    <thead>
                        <tr class="text-left text-[11px] font-semibold uppercase tracking-wide" style="color: #172342; border-bottom: 1px solid #E7E2D6;">
                            <th class="py-2.5 pl-5 pr-3 font-semibold">Date</th>
                            <th class="py-2.5 px-3 font-semibold">Booking</th>
                            <th class="py-2.5 px-3 font-semibold">Method</th>
                            <th class="py-2.5 px-3 font-semibold">Reference</th>
                            <th class="py-2.5 pl-3 pr-5 font-semibold text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y" style="border-color: #F3EEE2;">
                        @forelse ($customerPayments as $payment)
                            <tr class="{{ $payment->isVoided() ? 'opacity-50' : '' }}">
                                <td class="py-2.5 pl-5 pr-3 whitespace-nowrap" style="color: #172342;">{{ $payment->paid_at->format('d M Y') }}</td>
                                <td class="py-2.5 px-3"><a href="{{ route('bookings.show', $payment->booking) }}" class="hover:underline" style="color: #172342;">#{{ $payment->booking_id }}</a></td>
                                <td class="py-2.5 px-3" style="color: #718096;">{{ $payment->method->label() }}</td>
                                <td class="py-2.5 px-3" style="color: #718096;">{{ $payment->reference ?: '—' }}</td>
                                <td class="py-2.5 pl-3 pr-5 text-right tabular-nums font-semibold whitespace-nowrap" style="color: #172342;">
                                    {{ number_format($payment->amount, 2) }}
                                    @if ($payment->isVoided()) <x-status-badge color="slate" label="Voided" /> @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-6 text-center text-sm" style="color: #94A3B8;">No payments recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>

                {{-- Mobile: transaction rows --}}
                <div class="sm:hidden divide-y" style="border-color: #F3EEE2;">
                    @forelse ($customerPayments as $payment)
                        <div class="flex items-center justify-between gap-3 px-4 py-3 {{ $payment->isVoided() ? 'opacity-50' : '' }}">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold" style="color: #172342;">{{ number_format($payment->amount, 2) }}</p>
                                <p class="text-xs mt-0.5" style="color: #718096;">
                                    {{ $payment->paid_at->format('d M Y') }} &middot; {{ $payment->method->label() }}
                                    &middot; <a href="{{ route('bookings.show', $payment->booking) }}" class="hover:underline">#{{ $payment->booking_id }}</a>
                                </p>
                            </div>
                            @if ($payment->isVoided()) <x-status-badge color="slate" label="Voided" /> @endif
                        </div>
                    @empty
                        <p class="px-4 py-6 text-center text-sm" style="color: #94A3B8;">No payments recorded yet.</p>
                    @endforelse
                </div>
            </div>
        </section>

        {{-- Follow-ups — scheduling view, grouped by state --}}
        <section id="followups">
            <h2 class="text-sm font-semibold mb-3" style="color: #172342;">Follow-ups</h2>
            <div class="rounded-2xl bg-white p-5" style="border: 1px solid #E7E2D6;">
                @include('follow_ups._quick-add', ['subjectType' => 'customer', 'subjectId' => $customer->id])

                @if ($followUps->isEmpty())
                    <div class="flex items-center gap-2 mt-3 rounded-md px-3 py-2" style="background: #F8F7F3;">
                        <span class="h-1.5 w-1.5 rounded-full" style="background: #16A36A;"></span>
                        <p class="text-xs" style="color: #172342;">Nothing scheduled yet.</p>
                    </div>
                @else
                    @if ($overdueFollowUps->isNotEmpty())
                        <p class="text-[11px] font-semibold uppercase tracking-wide mt-4 mb-1" style="color: #B45309;">Overdue</p>
                        @foreach ($overdueFollowUps as $followUp)
                            @include('follow_ups._item', ['followUp' => $followUp])
                        @endforeach
                    @endif

                    @if ($upcomingFollowUps->isNotEmpty())
                        <p class="text-[11px] font-semibold uppercase tracking-wide mt-4 mb-1" style="color: #172342;">Upcoming</p>
                        @foreach ($upcomingFollowUps as $followUp)
                            @include('follow_ups._item', ['followUp' => $followUp])
                        @endforeach
                    @endif

                    @if ($decidedFollowUps->isNotEmpty())
                        <details class="mt-4">
                            <summary class="text-[11px] font-semibold uppercase tracking-wide cursor-pointer" style="color: #94A3B8;">Completed &amp; cancelled ({{ $decidedFollowUps->count() }})</summary>
                            <div class="mt-1">
                                @foreach ($decidedFollowUps as $followUp)
                                    @include('follow_ups._item', ['followUp' => $followUp])
                                @endforeach
                            </div>
                        </details>
                    @endif
                @endif
            </div>
        </section>

        {{-- Activity — chronological timeline, grouped by date --}}
        <section id="activity">
            <h2 class="text-sm font-semibold mb-3" style="color: #172342;">Activity</h2>
            <div class="rounded-2xl bg-white p-5" style="border: 1px solid #E7E2D6;">
                @if ($activities->isNotEmpty())
                    @foreach ($activities->groupBy(fn ($a) => $a->created_at->format('Y-m-d')) as $date => $dayActivities)
                        <p class="text-[11px] font-semibold uppercase tracking-wide mt-4 mb-2 first:mt-0" style="color: #94A3B8;">{{ \Illuminate\Support\Carbon::parse($date)->format('d M Y') }}</p>
                        <div class="relative">
                            @foreach ($dayActivities as $activity)
                                <div class="flex gap-3 pb-3 last:pb-0">
                                    <div class="flex flex-col items-center shrink-0">
                                        <span class="h-1.5 w-1.5 rounded-full mt-1.5" style="background: #D98262;"></span>
                                        @if (! $loop->last)<span class="w-px flex-1 mt-1" style="background: #F3EEE2;"></span>@endif
                                    </div>
                                    <div class="flex-1 min-w-0 text-sm">
                                        <div class="flex justify-between gap-2">
                                            <span style="color: #172342;">{{ $activity->description }}</span>
                                            <span class="text-xs shrink-0" style="color: #94A3B8;">{{ $activity->created_at->format('g:i A') }}</span>
                                        </div>
                                        <span class="text-xs" style="color: #94A3B8;">by {{ $activity->causer->name ?? 'System' }} &middot; {{ $activity->created_at->diffForHumans() }}</span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                @else
                    <p class="text-sm" style="color: #94A3B8;">No recorded activity yet.</p>
                @endif
            </div>
        </section>
    </div>
@endsection
