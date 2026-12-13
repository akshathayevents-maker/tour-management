{{-- One voucher per confirmed service. $back is set only for staff. Never show prices, costs, document numbers or staff notes here. --}}
@php
    use App\Enums\BookingStatus;
    use App\Support\WhatsApp;

    $trip = $booking->trip;
    $company = $booking->company;
    $names = $trip->travellers->pluck('name');
    $guests = $names->isEmpty() ? collect([$booking->customer->name]) : $names;
    $count = max($trip->travellers_count ?? 0, $guests->count());
    $help = $back ? null : WhatsApp::link($company->phone, "Hello {$company->name}, about my {$trip->destination} vouchers: ");
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $trip->destination }} vouchers from {{ $company->name }}</title>
    <meta property="og:title" content="Your {{ $trip->destination }} vouchers">
    <meta property="og:description" content="From {{ $company->name }}">
    @vite(['resources/css/app.css'])
</head>
<body class="qp">
    <main class="qp-page vc-page">
        @if ($back) <p class="vc-back"><a href="{{ $back }}">Back to booking</a></p> @endif
        <header class="qp-head">
            <p class="qp-company">{{ $company->name }}</p>
            <h1>{{ $trip->destination }}</h1>
            <p>
                Vouchers for {{ $booking->customer->name }}
                @if ($trip->start_date)<br>{{ $trip->start_date->format('j M Y') }}{{ $trip->end_date ? ' to '.$trip->end_date->format('j M Y') : '' }}@endif
            </p>
        </header>

        @if ($booking->status === BookingStatus::Cancelled)
            <p class="qp-notice is-old">This booking was cancelled, so its vouchers are no longer valid.</p>
        @elseif ($vouchers->isEmpty())
            <p class="qp-notice is-old">No vouchers are ready yet. Please check again later or ask {{ $company->name }}.</p>
        @endif

        @foreach ($vouchers as $item)
            @php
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
        @endforeach

        <footer class="qp-foot">
            @if ($help) <a href="{{ $help }}" class="qp-btn is-main">Get help on WhatsApp</a> @endif
            @if ($vouchers->isNotEmpty()) <button type="button" class="qp-btn" onclick="window.print()">Print or save as PDF</button> @endif
            <p>Questions? Contact {{ $company->name }}@if ($company->phone || $company->email): {{ collect([$company->phone, $company->email])->filter()->join(' or ') }}@endif.</p>
        </footer>
    </main>
</body>
</html>
