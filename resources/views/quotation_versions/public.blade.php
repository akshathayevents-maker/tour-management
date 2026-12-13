@php
    use App\Enums\QuotationVersionStatus as Stage;
    use App\Support\WhatsApp;

    $customer = $trip->customer;
    $notice = match (true) {
        $version->status === Stage::Accepted => ['ok', 'You have accepted this quotation.'],
        $version->status === Stage::Superseded => ['old', "This quotation was replaced by a newer one. Please ask {$company->name} for the latest."],
        $version->status === Stage::Rejected => ['old', 'This quotation is closed.'],
        $version->isExpired() => ['old', "This quotation was valid until {$version->valid_until->format('j M Y')}. Please ask {$company->name} for an updated price."],
        default => null,
    };
    $reply = WhatsApp::link($company->phone, "Hello {$company->name}, about my quotation for {$trip->destination}: ");
    $dates = match (true) {
        $trip->start_date && $trip->end_date => $trip->start_date->format('j M').' to '.$trip->end_date->format('j M Y'),
        $trip->start_date !== null => 'From '.$trip->start_date->format('j M Y'),
        default => 'To be decided',
    };
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $trip->destination }} quotation from {{ $company->name }}</title>
    <meta property="og:title" content="Your {{ $trip->destination }} quotation">
    <meta property="og:description" content="From {{ $company->name }}">
    @vite(['resources/css/app.css'])
</head>
<body class="qp">
    <main class="qp-page">
        <header class="qp-head">
            <p class="qp-company">{{ $company->name }}</p>
            <h1>{{ $trip->destination }}</h1>
            <p>Quotation for {{ $customer->name }}</p>
        </header>

        @if ($notice)
            <p class="qp-notice is-{{ $notice[0] }}">{{ $notice[1] }}</p>
        @endif

        <dl class="qp-facts">
            <div><dt>Travel dates</dt><dd>{{ $dates }}</dd></div>
            @if ($trip->travellers_count) <div><dt>Travellers</dt><dd>{{ $trip->travellers_count }}</dd></div> @endif
            @if ($version->valid_until && ! $notice) <div><dt>Price valid until</dt><dd>{{ $version->valid_until->format('j M Y') }}</dd></div> @endif
        </dl>

        <section aria-labelledby="qp-items">
            <h2 id="qp-items">What is included</h2>
            <ul class="qp-items">
                @foreach ($version->lineItems as $item)
                    <li>
                        <span>{{ $item->description }}@if ($item->category && $item->category !== \App\Enums\QuotationLineCategory::Other)<small>{{ $item->category->label() }}</small>@endif</span>
                        <b>{{ number_format((float) $item->sell_price, 2) }}</b>
                    </li>
                @endforeach
            </ul>
            <p class="qp-total"><span>Total</span><b>{{ number_format($version->totalSellPrice(), 2) }}</b></p>
        </section>

        @foreach (['Terms' => $version->terms, 'Notes' => $version->notes] as $label => $text)
            @if ($text)
                <section class="qp-text"><h2>{{ $label }}</h2><p>{{ $text }}</p></section>
            @endif
        @endforeach

        <footer class="qp-foot">
            @if ($reply) <a href="{{ $reply }}" class="qp-btn is-main">Reply on WhatsApp</a> @endif
            <button type="button" class="qp-btn" onclick="window.print()">Print or save as PDF</button>
            <p>
                Questions? Contact {{ $company->name }}@if ($company->phone || $company->email): {{ collect([$company->phone, $company->email])->filter()->join(' or ') }}@endif.
            </p>
        </footer>
    </main>
</body>
</html>
