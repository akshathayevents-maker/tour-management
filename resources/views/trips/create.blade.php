@extends('layouts.app')

@section('title', 'New trip')

@section('content')
    <a href="{{ route('trips.index') }}" class="inline-flex items-center gap-1.5 text-xs mb-3" style="color: #718096;">
        <svg class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M12.79 5.23a.75.75 0 01-.02 1.06L8.832 10l3.938 3.71a.75.75 0 11-1.04 1.08l-4.5-4.25a.75.75 0 010-1.08l4.5-4.25a.75.75 0 011.06.02z" clip-rule="evenodd" /></svg>
        Trips
    </a>

    {{-- Compact header — Meridian navy, matches every other workspace --}}
    <div class="relative overflow-hidden rounded-2xl mb-6" style="background: #FFFFFF; border: 1px solid #E7E2D6; box-shadow: 0 1px 2px rgba(15,23,42,.04);">
        <div class="absolute -top-16 -right-12 h-48 w-48 rounded-full opacity-[0.05] blur-3xl" style="background: radial-gradient(circle, #D98262, transparent 70%);"></div>
        <div class="relative px-6 py-5 sm:px-8">
            <p class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.2em] mb-2" style="color: #D98262;">
                <span class="h-px w-6" style="background: #D98262;"></span>
                New Journey
            </p>
            <h1 class="text-[24px] sm:text-[26px] font-semibold tracking-tight" style="color: #172342;">Plan a new journey</h1>
            <p class="mt-1 text-sm max-w-lg" style="color: #718096;">Set up the traveller, destination and dates. You can build the itinerary and booking after the trip is created.</p>
        </div>
    </div>

    @if ($customer || $enquiry)
        <div class="mb-5 flex flex-wrap items-center gap-2 rounded-lg px-4 py-2.5 text-sm" style="background: rgba(23,35,66,.04); border: 1px solid #E7E2D6;">
            <span class="text-xs font-semibold uppercase tracking-wide" style="color: #172342;">Connected to</span>
            @if ($customer)
                <span style="color: #172342;">{{ $customer->name }}</span>
            @endif
            @if ($enquiry)
                @if ($customer)<span style="color: #94A3B8;">&middot;</span>@endif
                <a href="{{ route('enquiries.show', $enquiry) }}" class="hover:underline" style="color: #172342;">{{ $enquiry->destination }} enquiry</a>
            @endif
        </div>
    @endif

    {{-- Mobile compact summary --}}
    <div class="md:hidden mb-5 rounded-xl bg-white px-4 py-3 flex items-center justify-between gap-3" style="border: 1px solid #E7E2D6;">
        <div class="min-w-0">
            <p class="text-[11px] font-semibold uppercase tracking-wide" style="color: #94A3B8;">Summary</p>
            <p id="mobile-summary-text" class="text-sm truncate" style="color: #172342;">Fill in the form to build a summary</p>
        </div>
        <span class="shrink-0 inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-medium" style="background: rgba(215,185,142,.18); color: #B45309;">New trip</span>
    </div>

    <form method="POST" action="{{ route('trips.store') }}" class="pb-24 md:pb-0" id="trip-form"
          oninput="const cSel = document.getElementById('customer_id');
                   const custName = (cSel ? cSel.options[cSel.selectedIndex]?.text.split(' · ')[0] : null) || '{{ $customer?->name }}' || 'Not selected';
                   document.getElementById('preview-customer').textContent = custName;
                   const destVal = document.getElementById('destination').value.trim();
                   document.getElementById('preview-dest').textContent = destVal || 'Not specified';
                   document.getElementById('preview-title').textContent = destVal || 'New journey';
                   const s = document.getElementById('start_date').value, e = document.getElementById('end_date').value;
                   document.getElementById('preview-dates').textContent = (s || e) ? [s, e].filter(Boolean).join(' – ') : 'Not specified';
                   if (s && e) {
                       const nights = Math.round((new Date(e) - new Date(s)) / 86400000);
                       document.getElementById('preview-duration').textContent = nights > 0 ? (nights + ' night' + (nights > 1 ? 's' : '') + ' · ' + (nights + 1) + ' days') : '';
                   } else { document.getElementById('preview-duration').textContent = ''; }
                   const t = document.getElementById('travellers_count').value;
                   document.getElementById('preview-travellers').textContent = t || '—';
                   document.getElementById('mobile-summary-text').textContent = [destVal, custName !== 'Not selected' ? custName : null].filter(Boolean).join(' · ') || 'Fill in the form to build a summary';">
        @csrf

        @if ($enquiry)
            <input type="hidden" name="enquiry_id" value="{{ $enquiry->id }}">
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-x-8 gap-y-8">
            {{-- Main form --}}
            <div class="lg:col-span-2 rounded-2xl bg-white px-5 sm:px-7" style="border: 1px solid #E7E2D6;">
                {{-- Traveller --}}
                <section class="py-5 sm:py-6" style="border-bottom: 1px solid #E7E2D6;">
                    <div class="flex items-baseline gap-2 mb-1">
                        <span class="text-xs font-semibold tabular-nums" style="color: #B45309;">01</span>
                        <h3 class="text-sm font-semibold" style="color: #172342;">Traveller</h3>
                    </div>
                    <p class="text-xs mb-3 sm:mb-4" style="color: #718096;">Who is this journey for?</p>

                    @if ($customer)
                        <input type="hidden" name="customer_id" value="{{ $customer->id }}">
                        <div class="flex items-center gap-2.5">
                            <x-avatar :name="$customer->name" size="sm" />
                            <div>
                                <p class="text-sm font-medium" style="color: #172342;">{{ $customer->name }}</p>
                                <p class="text-xs" style="color: #718096;">{{ $customer->phone }}</p>
                            </div>
                        </div>
                    @else
                        <label for="customer_id" class="block text-sm font-medium mb-1.5" style="color: #374151;">Customer <span style="color: #D99A28;">*</span></label>
                        <select id="customer_id" name="customer_id" required class="block w-full rounded-[10px] text-[15px] py-3 px-3.5" style="border: 1.5px solid #E7E2D6;">
                            <option value="">Select a customer</option>
                            @foreach (\App\Models\Customer::orderBy('name')->get() as $option)
                                <option value="{{ $option->id }}" @selected(old('customer_id') == $option->id)>
                                    {{ $option->name }} &middot; {{ $option->phone }}
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1.5 text-xs" style="color: #94A3B8;">Don't see them? Add a customer first.</p>
                        @error('customer_id')<p class="mt-1.5 text-xs" style="color: #D99A28;">{{ $message }}</p>@enderror
                    @endif
                </section>

                {{-- Journey --}}
                <section class="py-5 sm:py-6" style="border-bottom: 1px solid #E7E2D6;">
                    <div class="flex items-baseline gap-2 mb-1">
                        <span class="text-xs font-semibold tabular-nums" style="color: #B45309;">02</span>
                        <h3 class="text-sm font-semibold" style="color: #172342;">Journey</h3>
                    </div>
                    <p class="text-xs mb-3 sm:mb-4" style="color: #718096;">Where is this holiday going?</p>

                    <label for="destination" class="block text-sm font-medium mb-1.5" style="color: #374151;">Destination <span style="color: #D99A28;">*</span></label>
                    <input id="destination" name="destination" value="{{ old('destination', $enquiry->destination ?? '') }}" required autofocus
                           placeholder="e.g. Goa Family Escape"
                           class="block w-full rounded-[10px] text-[15px] font-medium py-3 px-3.5" style="border: 1.5px solid #E7E2D6; color: #172342;">
                    @error('destination')<p class="mt-1.5 text-xs" style="color: #D99A28;">{{ $message }}</p>@enderror
                </section>

                {{-- Travel dates --}}
                <section class="py-5 sm:py-6" style="border-bottom: 1px solid #E7E2D6;">
                    <div class="flex items-baseline gap-2 mb-1">
                        <span class="text-xs font-semibold tabular-nums" style="color: #B45309;">03</span>
                        <h3 class="text-sm font-semibold" style="color: #172342;">Travel dates</h3>
                    </div>
                    <p class="text-xs mb-3 sm:mb-4" style="color: #718096;">Set the beginning and end of the journey.</p>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="start_date" class="block text-sm font-medium mb-1.5" style="color: #374151;">Departure</label>
                            <input id="start_date" type="date" name="start_date"
                                   value="{{ old('start_date', optional($enquiry->start_date ?? null)->format('Y-m-d')) }}"
                                   class="block w-full rounded-[10px] text-[15px] py-3 px-3.5" style="border: 1.5px solid #E7E2D6;">
                            @error('start_date')<p class="mt-1.5 text-xs" style="color: #D99A28;">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="end_date" class="block text-sm font-medium mb-1.5" style="color: #374151;">Return</label>
                            <input id="end_date" type="date" name="end_date"
                                   value="{{ old('end_date', optional($enquiry->end_date ?? null)->format('Y-m-d')) }}"
                                   class="block w-full rounded-[10px] text-[15px] py-3 px-3.5" style="border: 1.5px solid #E7E2D6;">
                            @error('end_date')<p class="mt-1.5 text-xs" style="color: #D99A28;">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="travellers_count" class="block text-sm font-medium mb-1.5" style="color: #374151;">Travellers</label>
                            <input id="travellers_count" type="number" inputmode="numeric" min="1" name="travellers_count"
                                   value="{{ old('travellers_count', ($enquiry->adults ?? 0) + ($enquiry->children ?? 0) ?: '') }}"
                                   placeholder="Number of travellers"
                                   class="block w-full rounded-[10px] text-[15px] py-3 px-3.5" style="border: 1.5px solid #E7E2D6;">
                            @error('travellers_count')<p class="mt-1.5 text-xs" style="color: #D99A28;">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </section>

                {{-- Desktop actions --}}
                <div class="hidden md:flex items-center justify-end gap-2 py-5" style="border-top: 1px solid #E7E2D6;">
                    <a href="{{ route('trips.index') }}" class="inline-flex items-center rounded-lg px-4 py-2.5 text-sm font-medium" style="border: 1px solid #E7E2D6; color: #718096;">Cancel</a>
                    <button type="submit" class="inline-flex items-center rounded-lg px-4 py-2.5 text-sm font-semibold" style="background: #172342; color: #fff;">Create trip</button>
                </div>
            </div>

            {{-- Sidebar --}}
            <div class="hidden lg:block lg:sticky lg:top-20 lg:self-start space-y-4">
                <div class="rounded-2xl bg-white p-5" style="border: 1px solid #E7E2D6;">
                    <div class="text-center pb-4">
                        <div class="flex items-center justify-center gap-2 mb-3">
                            <span class="h-px w-6" style="background: #E7E2D6;"></span>
                            <svg class="h-4 w-4" style="color: #D98262;" viewBox="0 0 24 24" fill="currentColor"><path d="M8.161 2.58a1.5 1.5 0 011.678 0l4.144 2.796 4.144-2.796a1.5 1.5 0 012.373 1.229v13.564a1.5 1.5 0 01-.878 1.363l-5.639 2.579a1.5 1.5 0 01-1.259 0L8.5 18.084l-4.144 2.796A1.5 1.5 0 012 19.65V6.087a1.5 1.5 0 01.878-1.363l5.283-2.144z" /></svg>
                            <span class="h-px w-6" style="background: #E7E2D6;"></span>
                        </div>
                        <p id="preview-title" class="text-sm font-semibold" style="color: #172342;">New journey</p>
                    </div>
                    <dl class="space-y-3 text-sm pt-4" style="border-top: 1px solid #E7E2D6;">
                        <div>
                            <dt class="text-xs" style="color: #94A3B8;">Traveller</dt>
                            <dd id="preview-customer" class="font-medium" style="color: #172342;">{{ $customer?->name ?: 'Not selected' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs" style="color: #94A3B8;">Destination</dt>
                            <dd id="preview-dest" class="font-medium" style="color: #172342;">{{ old('destination', $enquiry->destination ?? null) ?: 'Not specified' }}</dd>
                        </div>
                        @php
                            $previewStart = old('start_date', optional($enquiry->start_date ?? null)->format('Y-m-d'));
                            $previewEnd = old('end_date', optional($enquiry->end_date ?? null)->format('Y-m-d'));
                            $previewNights = ($previewStart && $previewEnd) ? \Carbon\Carbon::parse($previewStart)->diffInDays(\Carbon\Carbon::parse($previewEnd)) : null;
                        @endphp
                        <div>
                            <dt class="text-xs" style="color: #94A3B8;">Travel dates</dt>
                            <dd id="preview-dates" class="font-medium" style="color: #172342;">{{ $previewStart || $previewEnd ? collect([$previewStart, $previewEnd])->filter()->join(' – ') : 'Not specified' }}</dd>
                            <dd id="preview-duration" class="text-xs mt-0.5" style="color: #94A3B8;">{{ $previewNights > 0 ? "{$previewNights} night".($previewNights > 1 ? 's' : '').' · '.($previewNights + 1).' days' : '' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs" style="color: #94A3B8;">Travellers</dt>
                            <dd id="preview-travellers" class="font-medium" style="color: #172342;">{{ old('travellers_count', ($enquiry->adults ?? 0) + ($enquiry->children ?? 0)) ?: '—' }}</dd>
                        </div>
                    </dl>
                </div>

                <div class="rounded-2xl p-5" style="background: #F8F7F3; border: 1px solid #E7E2D6;">
                    <p class="text-[11px] font-semibold uppercase tracking-wide mb-3" style="color: #172342;">What happens next</p>
                    <ol class="space-y-3">
                        <li class="flex gap-2.5">
                            <span class="shrink-0 flex h-5 w-5 items-center justify-center rounded-full text-[10px] font-semibold" style="background: #172342; color: #D98262;">01</span>
                            <div><p class="text-sm font-medium" style="color: #172342;">Trip created</p><p class="text-xs" style="color: #718096;">Journey is set up</p></div>
                        </li>
                        <li class="flex gap-2.5">
                            <span class="shrink-0 flex h-5 w-5 items-center justify-center rounded-full text-[10px] font-semibold" style="background: #E7E2D6; color: #718096;">02</span>
                            <div><p class="text-sm font-medium" style="color: #172342;">Itinerary</p><p class="text-xs" style="color: #718096;">Build the day-by-day plan</p></div>
                        </li>
                        <li class="flex gap-2.5">
                            <span class="shrink-0 flex h-5 w-5 items-center justify-center rounded-full text-[10px] font-semibold" style="background: #E7E2D6; color: #718096;">03</span>
                            <div><p class="text-sm font-medium" style="color: #172342;">Quotation</p><p class="text-xs" style="color: #718096;">Price the journey</p></div>
                        </li>
                        <li class="flex gap-2.5">
                            <span class="shrink-0 flex h-5 w-5 items-center justify-center rounded-full text-[10px] font-semibold" style="background: #E7E2D6; color: #718096;">04</span>
                            <div><p class="text-sm font-medium" style="color: #172342;">Booking</p><p class="text-xs" style="color: #718096;">Confirm and manage payments</p></div>
                        </li>
                    </ol>
                </div>
            </div>
        </div>

        {{-- Mobile sticky action bar --}}
        <div class="md:hidden fixed bottom-0 inset-x-0 z-20 bg-white/95 backdrop-blur px-4 py-3 flex items-center gap-2" style="border-top: 1px solid #E7E2D6; padding-bottom: calc(0.75rem + env(safe-area-inset-bottom));">
            <a href="{{ route('trips.index') }}" class="flex-1 inline-flex items-center justify-center rounded-lg py-2.5 text-sm font-medium" style="border: 1px solid #E7E2D6; color: #718096;">Cancel</a>
            <button type="submit" class="flex-1 inline-flex items-center justify-center rounded-lg py-2.5 text-sm font-semibold" style="background: #172342; color: #fff;">Create trip</button>
        </div>
    </form>
@endsection
