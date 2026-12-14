{{-- One voucher. Expects $item, $booking, $trip and $company. Never show prices, costs, document numbers or staff notes here. --}}
@php
    $names = $trip->travellers->pluck('name');
    $guests = $names->isEmpty() ? collect([$booking->customer->name]) : $names;
    $count = max($trip->travellers_count ?? 0, $guests->count());
    $start = $item->start_at;
    $end = $item->end_at && $start && ! $item->end_at->isSameDay($start) ? $item->end_at : null;
    $isHotel = $item->category === \App\Enums\QuotationLineCategory::Hotel;
    $nights = $isHotel && $end ? (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) : null;
    $provider = $item->supplier?->name ?? $item->supplier_name_snapshot;
    $providerPhone = $item->supplier?->phone ?? $item->supplier_phone_snapshot;
@endphp
<section class="vc" aria-labelledby="vc-{{ $item->id }}">
    <div class="vc-top">
        <div>
            <p class="vc-kind">{{ $item->category && $item->category !== \App\Enums\QuotationLineCategory::Other ? $item->category->label().' voucher' : 'Service voucher' }}</p>
            <h2 id="vc-{{ $item->id }}">{{ $item->description }}</h2>
        </div>
        <p class="vc-no">Voucher<b>{{ $booking->id }}-{{ $item->id }}</b></p>
    </div>
    <dl class="vc-facts">
        @if ($item->confirmation_number) <div class="is-ref"><dt>Confirmation number</dt><dd>{{ $item->confirmation_number }}</dd></div> @endif
        @if ($provider) <div class="is-wide"><dt>Provided by</dt><dd>{{ $provider }}</dd>@if ($providerPhone)<dd class="vc-sub"><a href="tel:{{ preg_replace('/[^\d+]/', '', $providerPhone) }}">{{ $providerPhone }}</a></dd>@endif</div> @endif
        <div><dt>{{ $isHotel && $end ? 'Check-in' : 'Date' }}</dt><dd>{{ $start?->format('D, j M Y') ?? 'To be confirmed' }}</dd></div>
        @if ($end) <div><dt>{{ $isHotel ? 'Check-out' : 'Until' }}</dt><dd>{{ $end->format('D, j M Y') }}</dd>@if ($nights)<dd class="vc-sub">{{ $nights }} {{ Str::plural('night', $nights) }}</dd>@endif</div> @endif
        <div class="is-wide"><dt>{{ $count }} {{ Str::plural('guest', $count) }}</dt><dd>{{ $guests->join(', ') }}@if ($count > $guests->count()) and {{ $count - $guests->count() }} more @endif</dd></div>
        @if ($item->voucher_note) <div class="is-wide"><dt>Please note</dt><dd class="vc-note">{{ $item->voucher_note }}</dd></div> @endif
    </dl>
    <p class="vc-issuer">Booked by {{ $company->name }}{{ $company->phone ? ', '.$company->phone : '' }}</p>
</section>
