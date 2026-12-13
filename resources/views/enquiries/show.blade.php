@extends('layouts.app')

@section('title', $enquiry->destination)

@section('content')
    @php
        $hasTrip = (bool) $enquiry->trip;
        $hasQuotationSent = $latestVersion && $latestVersion->status !== \App\Enums\QuotationVersionStatus::Draft;
        $hasQuotationAccepted = $quotation && $quotation->acceptedVersion();
        $hasBooking = (bool) $booking;
        $isBookingConfirmed = $booking && $booking->status === \App\Enums\BookingStatus::Confirmed;
    @endphp

    {{-- Enquiry dossier hero --}}
    <div class="relative rounded-2xl bg-gradient-to-br from-brand-900 via-brand-800 to-brand-700 px-6 py-6 sm:px-8 sm:py-7 mb-6">
        <span class="absolute inset-0 overflow-hidden rounded-2xl pointer-events-none"><svg class="absolute -right-8 -bottom-10 h-48 w-48 text-white/[0.05]" viewBox="0 0 24 24" fill="currentColor"><path d="M8.161 2.58a1.5 1.5 0 011.678 0l4.144 2.796 4.144-2.796a1.5 1.5 0 012.373 1.229v13.564a1.5 1.5 0 01-.878 1.363l-5.639 2.579a1.5 1.5 0 01-1.259 0L8.5 18.084l-4.144 2.796A1.5 1.5 0 012 19.65V6.087a1.5 1.5 0 01.878-1.363l5.283-2.144z" /></svg></span>
        <div class="relative flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 mb-2">
                    <x-status-badge :color="$enquiry->status->badgeColor()" :label="$enquiry->status->label()" class="!bg-white/10 !text-white !ring-white/20" />
                    @if ($enquiry->lead)
                        <a href="{{ route('leads.show', $enquiry->lead) }}" class="text-xs text-brand-300 hover:text-white">
                            Originated from a lead
                        </a>
                    @endif
                </div>
                <h2 class="text-2xl sm:text-[26px] font-semibold tracking-tight text-white">{{ $enquiry->destination }}</h2>
                <p class="mt-1 text-sm text-brand-200">
                    For <a href="{{ route('customers.show', $enquiry->customer) }}" class="text-white hover:underline">{{ $enquiry->customer->name }}</a>
                    &middot; {{ $enquiry->customer->phone }}
                </p>
            </div>
            <div class="flex flex-wrap items-start gap-2">
                @if ($supplierCheck)
                    <x-button tag="a" href="{{ $supplierCheck }}" size="sm" class="!bg-white/10 !border-white/15 !text-white hover:!bg-white/15">Check suppliers</x-button>
                @endif
                @if ($enquiry->trip)
                    <x-button tag="a" href="{{ route('trips.show', $enquiry->trip) }}" size="sm" class="!bg-white/10 !border-white/15 !text-white hover:!bg-white/15">View trip</x-button>
                @else
                    <x-button tag="a" href="{{ route('trips.create', ['enquiry_id' => $enquiry->id]) }}" size="sm" class="!bg-white/10 !border-white/15 !text-white hover:!bg-white/15">Start planning</x-button>
                @endif
                @if ($enquiry->status->isOpen())
                    <details class="relative" @if ($errors->has('lost_reason')) open @endif>
                        <summary class="list-none cursor-pointer rounded-md bg-white/10 border border-white/15 text-red-200 text-[13px] font-medium px-3.5 py-2 hover:bg-red-500/20 hover:text-white">
                            Mark as lost
                        </summary>
                        <form method="POST" action="{{ route('enquiries.lost', $enquiry) }}"
                              class="sm:absolute sm:right-0 mt-1 w-64 sm:w-72 bg-white rounded-md shadow-lg border border-slate-200 p-3 z-10 space-y-2">
                            @csrf
                            @method('PATCH')
                            <label for="lost_reason" class="block text-xs text-slate-600">Why was it lost? <span class="text-red-600">*</span></label>
                            <textarea id="lost_reason" name="lost_reason" rows="2" required maxlength="2000" placeholder="Price, dates, chose another agency"
                                      class="block w-full rounded-md border border-slate-400 px-3 py-2 text-slate-800 shadow-sm text-sm">{{ old('lost_reason') }}</textarea>
                            <button type="submit" class="w-full rounded-md bg-red-600 text-white text-xs font-medium px-3 py-2 hover:bg-red-700">
                                Confirm lost
                            </button>
                        </form>
                    </details>
                @endif
                <x-button tag="a" href="{{ route('enquiries.edit', $enquiry) }}" size="sm" class="!bg-white/10 !border-white/15 !text-white hover:!bg-white/15">Edit</x-button>
            </div>
        </div>

        <div class="relative mt-5 flex flex-wrap gap-x-8 gap-y-3 border-t border-white/10 pt-4">
            <div>
                <p class="text-[11px] font-medium uppercase tracking-wide text-brand-300">Travel dates</p>
                <p class="text-sm font-medium text-white mt-0.5">
                    @if ($enquiry->start_date)
                        {{ $enquiry->start_date->format('d M Y') }}@if ($enquiry->end_date) &ndash; {{ $enquiry->end_date->format('d M Y') }}@endif
                    @elseif ($enquiry->travel_month)
                        {{ $enquiry->travel_month->format('F Y') }}, dates not fixed
                    @else
                        Not set
                    @endif
                </p>
            </div>
            @if ($enquiry->adults || $enquiry->children)
                <div>
                    <p class="text-[11px] font-medium uppercase tracking-wide text-brand-300">Travellers</p>
                    <p class="text-sm font-medium text-white mt-0.5">{{ $enquiry->adults ?? 0 }} adults, {{ $enquiry->children ?? 0 }} children</p>
                </div>
            @endif
            @if ($enquiry->budget)
                <div>
                    <p class="text-[11px] font-medium uppercase tracking-wide text-brand-300">Budget</p>
                    <p class="text-sm font-medium text-accent-400 mt-0.5">{{ number_format($enquiry->budget, 2) }}</p>
                </div>
            @endif
            @if ($enquiry->trip)
                <div>
                    <p class="text-[11px] font-medium uppercase tracking-wide text-brand-300">Trip status</p>
                    <a href="{{ route('trips.show', $enquiry->trip) }}" class="text-sm font-medium text-white mt-0.5 hover:underline inline-flex items-center gap-1.5">
                        {{ $enquiry->trip->status->label() }}
                        @if ($booking)
                            &middot; Booking {{ $booking->status->label() }}
                        @endif
                    </a>
                </div>
            @endif
        </div>
    </div>

    <x-owner-bar :record="$enquiry" type="enquiry" class="mb-6" />

    @if ($enquiry->lost_reason && ! $enquiry->status->isOpen())
        <div class="rounded-2xl bg-white border border-slate-200 px-5 py-4 mb-6">
            <p class="text-sm font-semibold text-slate-700">Why it did not go ahead</p>
            <p class="mt-1 text-sm text-slate-600 whitespace-pre-line">{{ $enquiry->lost_reason }}</p>
        </div>
    @endif

    {{-- Journey progress — the "understand everything at a glance" strip --}}
    <div class="rounded-2xl bg-white border border-slate-100 px-5 py-4 mb-6">
        <div class="flex items-center">
            @php
                $steps = [
                    ['label' => 'Enquiry', 'done' => true],
                    ['label' => 'Trip planned', 'done' => $hasTrip],
                    ['label' => 'Quotation sent', 'done' => $hasQuotationSent],
                    ['label' => 'Accepted', 'done' => $hasQuotationAccepted],
                    ['label' => 'Booking confirmed', 'done' => $isBookingConfirmed],
                ];
            @endphp
            @foreach ($steps as $i => $step)
                <div class="flex items-center {{ $i < count($steps) - 1 ? 'flex-1' : '' }}">
                    <div class="flex flex-col items-center shrink-0">
                        <span class="h-2.5 w-2.5 rounded-full {{ $step['done'] ? 'bg-accent-500' : 'bg-slate-200' }}"></span>
                        <span class="mt-1.5 text-[11px] font-medium whitespace-nowrap {{ $step['done'] ? 'text-slate-700' : 'text-slate-400' }}">{{ $step['label'] }}</span>
                    </div>
                    @if ($i < count($steps) - 1)
                        <span class="flex-1 h-px mx-2 {{ $steps[$i + 1]['done'] ? 'bg-accent-500' : 'bg-slate-200' }}"></span>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
            {{-- Quotation & booking at a glance --}}
            @if ($quotation || $booking)
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    @if ($latestVersion)
                        <a href="{{ route('quotation-versions.show', $latestVersion) }}" class="block rounded-2xl bg-white border border-slate-100 px-5 py-4 hover:border-accent-300 transition-colors">
                            <div class="flex items-center justify-between gap-2 mb-2">
                                <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Quotation V{{ $latestVersion->version_number }}</p>
                                <x-status-badge :color="$latestVersion->status->badgeColor()" :label="$latestVersion->status->label()" />
                            </div>
                            <p class="text-xl font-semibold text-brand-700 tabular-nums">{{ number_format($latestVersion->totalSellPrice(), 2) }}</p>
                            <p class="text-xs text-slate-400 mt-1">
                                @if ($latestVersion->valid_until)
                                    Valid until {{ $latestVersion->valid_until->format('d M Y') }}
                                @else
                                    No expiry set
                                @endif
                            </p>
                        </a>
                    @endif

                    @if ($booking)
                        <a href="{{ route('bookings.show', $booking) }}" class="block rounded-2xl bg-white border border-slate-100 px-5 py-4 hover:border-accent-300 transition-colors">
                            <div class="flex items-center justify-between gap-2 mb-2">
                                <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Booking #{{ $booking->id }}</p>
                                <x-status-badge :color="$booking->status->badgeColor()" :label="$booking->status->label()" />
                            </div>
                            <p class="text-xl font-semibold text-brand-700 tabular-nums">{{ number_format($booking->totalSellPrice(), 2) }}</p>
                            <p class="text-xs mt-1 {{ $booking->amountRemaining() > 0 ? 'text-accent-500 font-medium' : 'text-slate-400' }}">
                                @if ($booking->amountRemaining() > 0)
                                    {{ number_format($booking->amountRemaining(), 2) }} due
                                @else
                                    Paid in full
                                @endif
                            </p>
                        </a>
                    @endif
                </div>
            @endif

            <x-summary-panel title="Travel requirements">
                <dl class="divide-y divide-slate-50">
                    <x-detail-row label="Hotel category">{{ $enquiry->hotel_category ?? '—' }}</x-detail-row>
                    <x-detail-row label="Meal plan">{{ $enquiry->meal_plan ?? '—' }}</x-detail-row>
                    <x-detail-row label="Transport">{{ $enquiry->transport_required === null ? '—' : ($enquiry->transport_required ? 'Required' : 'Not required') }}</x-detail-row>
                </dl>
                @if ($enquiry->notes)
                    <p class="mt-3 text-sm text-slate-600 border-t border-slate-100 pt-3">{{ $enquiry->notes }}</p>
                @endif
            </x-summary-panel>
        </div>

        <div class="space-y-6">
            <x-summary-panel title="Follow-ups">
                <x-slot:actions>
                    @if ($followUps->isNotEmpty())
                        @php $overdueCount = $followUps->filter(fn ($f) => $f->isOverdue())->count(); @endphp
                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold"
                              style="background: {{ $overdueCount ? '#FBEAE3' : '#F8F7F3' }}; color: {{ $overdueCount ? '#B45309' : '#172342' }};">
                            {{ $overdueCount ? $overdueCount.' overdue' : $followUps->count().' pending' }}
                        </span>
                    @endif
                </x-slot:actions>
                @include('follow_ups._quick-add', ['subjectType' => 'enquiry', 'subjectId' => $enquiry->id])
                @forelse ($followUps as $followUp)
                    @include('follow_ups._item', ['followUp' => $followUp, 'hideSubject' => true])
                @empty
                    <div class="flex items-center gap-2 mt-3 rounded-md px-3 py-2" style="background: #F8F7F3;">
                        <span class="h-1.5 w-1.5 rounded-full" style="background: #16A36A;"></span>
                        <p class="text-xs" style="color: #172342;">Nothing pending — all caught up.</p>
                    </div>
                @endforelse
            </x-summary-panel>

            {{-- Activity --}}
            @if ($activities->isNotEmpty())
                <x-summary-panel title="Activity">
                    <div class="relative">
                        @foreach ($activities as $activity)
                            <div class="flex gap-3 pb-3 last:pb-0">
                                <div class="flex flex-col items-center shrink-0">
                                    <span class="h-1.5 w-1.5 rounded-full bg-brand-400 mt-1.5"></span>
                                    @if (! $loop->last)<span class="w-px flex-1 bg-slate-100 mt-1"></span>@endif
                                </div>
                                <div class="flex-1 min-w-0 text-sm">
                                    <div class="flex justify-between gap-2">
                                        <span class="text-slate-600">{{ $activity->description }}</span>
                                        <span class="text-xs text-slate-400 shrink-0">{{ $activity->created_at->diffForHumans() }}</span>
                                    </div>
                                    <span class="text-xs text-slate-400">by {{ $activity->causer->name ?? 'System' }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </x-summary-panel>
            @endif
        </div>
    </div>
@endsection
