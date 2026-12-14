{{-- One voucher per confirmed service. $back is set only for staff. --}}
@php
    use App\Enums\BookingStatus;
    use App\Support\WhatsApp;

    $trip = $booking->trip;
    $company = $booking->company;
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
            @include('vouchers._card')
        @endforeach

        <footer class="qp-foot">
            @if ($help) <a href="{{ $help }}" class="qp-btn is-main">Get help on WhatsApp</a> @endif
            @if ($vouchers->isNotEmpty()) <button type="button" class="qp-btn" onclick="window.print()">Print or save as PDF</button> @endif
            <p>Questions? Contact {{ $company->name }}@if ($company->phone || $company->email): {{ collect([$company->phone, $company->email])->filter()->join(' or ') }}@endif.</p>
        </footer>
    </main>
</body>
</html>
