@php
    use App\Enums\QuotationVersionStatus as Stage;
    use App\Support\WhatsApp;

    $customer = $trip->customer;
    $open = $version->isOpenForAnswer();
    $asked = $version->isChangeWanted();
    $total = number_format($version->totalSellPrice(), 2);
    $notice = match (true) {
        $version->status === Stage::Accepted => ['ok', 'You have accepted this quotation'.($version->customer_accepted_at ? ' on '.$version->customer_accepted_at->format('j M Y') : '').". {$company->name} will contact you about the booking."],
        $version->status === Stage::Superseded || $version->hasNewerOffer() => ['old', "This quotation was replaced by a newer one. Please ask {$company->name} for the latest."],
        $version->status === Stage::Rejected => ['old', 'This quotation is closed.'],
        $version->isExpired() => ['old', "This quotation was valid until {$version->valid_until->format('j M Y')}. Please ask {$company->name} for an updated price."],
        ! $open => ['old', "This trip is no longer open. Please contact {$company->name}."],
        default => null,
    };
    $unsent = session('unsent');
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
            <p class="qp-notice is-{{ $notice[0] }}" id="answer" role="status">{{ $notice[1] }}</p>
        @endif
        @if ($unsent && ! $open)
            <div class="qp-notice is-old"><p>Your change was not sent. You wrote:</p><p class="qp-words">{{ $unsent }}</p></div>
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
            <p class="qp-total"><span>Total</span><b>{{ $total }}</b></p>
        </section>

        @foreach (['Terms' => $version->terms, 'Notes' => $version->notes] as $label => $text)
            @if ($text)
                <section class="qp-text"><h2>{{ $label }}</h2><p>{{ $text }}</p></section>
            @endif
        @endforeach

        @if ($open)
            <section class="qp-answer" id="answer" aria-labelledby="qp-answer">
                <h2 id="qp-answer">Your answer</h2>
                @if ($asked)
                    <div class="qp-asked" role="status">
                        <p><b>Your change was sent to {{ $company->name }}</b> on {{ $version->change_requested_at->format('j M Y') }}. They will contact you.</p>
                        <p class="qp-words">{{ $version->change_request }}</p>
                    </div>
                @endif
                @if ($isStaff)
                    <p class="qp-hint">You are signed in as staff. Your customer sees two buttons here: "Accept" and "Ask for a change".</p>
                @else
                    {{-- Opening a box first means a stray tap never accepts. Works without scripts. --}}
                    <details class="qp-choice is-yes" name="answer">
                        <summary class="qp-btn is-main">{{ $asked ? 'Accept as it is' : 'Accept' }}</summary>
                        <form method="POST" action="{{ route('quotations.public.accept', $token) }}">
                            <p>You accept this quotation for {{ $trip->destination }}, total <b>{{ $total }}</b>. {{ $company->name }} will then contact you about the booking. No payment is taken here.</p>
                            <button type="submit" class="qp-btn is-main">Yes, I accept</button>
                        </form>
                    </details>
                    <details class="qp-choice" name="answer" @if ($errors->has('change_request')) open @endif>
                        <summary class="qp-btn">{{ $asked ? 'Change my request' : 'Ask for a change' }}</summary>
                        <form method="POST" action="{{ route('quotations.public.change', $token) }}">
                            <label for="change_request">What would you like to change?</label>
                            <textarea id="change_request" name="change_request" rows="4" maxlength="1000" required placeholder="e.g. One more night, or a cheaper hotel"
                                @error('change_request') aria-invalid="true" aria-describedby="change-error" @enderror>{{ old('change_request', $asked ? $version->change_request : '') }}</textarea>
                            @error('change_request') <p class="qp-error" id="change-error">{{ $message }}</p> @enderror
                            <button type="submit" class="qp-btn is-main">Send to {{ $company->name }}</button>
                        </form>
                    </details>
                @endif
            </section>
        @endif

        <footer class="qp-foot">
            @if ($reply) <a href="{{ $reply }}" class="qp-btn {{ $open ? '' : 'is-main' }}">{{ $open ? 'Ask a question on WhatsApp' : 'Reply on WhatsApp' }}</a> @endif
            <button type="button" class="qp-btn" onclick="window.print()">Print or save as PDF</button>
            <p>
                Questions? Contact {{ $company->name }}@if ($company->phone || $company->email): {{ collect([$company->phone, $company->email])->filter()->join(' or ') }}@endif.
            </p>
        </footer>
    </main>
</body>
</html>
