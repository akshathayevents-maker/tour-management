@extends('layouts.app')

@section('title', "Quotation V{$quotationVersion->version_number}")

@section('content')
@php
    use App\Enums\QuotationVersionStatus as Stage;

    $customer = $trip->customer;
    $versions = $quotationVersion->quotation->versions;
    $accepted = $quotationVersion->quotation->acceptedVersion();
    $name = "V{$quotationVersion->version_number}";
    $items = $quotationVersion->lineItems;
    $isDraft = $quotationVersion->isEditable();
    $expired = $quotationVersion->isExpired();
    $waiting = $quotationVersion->status === Stage::Sent && ! $expired;
    $canRevise = ! $isDraft && ! $versions->contains->isEditable() && $journey['next']['label'] !== 'Make a new version';

    $total = $quotationVersion->totalSellPrice();
    $cost = $quotationVersion->totalCost();
    $profit = $quotationVersion->estimatedMargin();
    $noCost = $items->whereNull('cost')->count();
    $budget = $trip->enquiry?->budget;
    $over = $budget && $total ? $total - (float) $budget : null;
    $people = $trip->travellers_count;
    $valid = $quotationVersion->valid_until;
    $daysLeft = $valid ? (int) today()->diffInDays($valid->copy()->startOfDay(), false) : null;
    $followUpPanel = ['subjectType' => 'trip', 'subjectId' => $trip->id, 'hideSubject' => true, 'placeholder' => 'e.g. Call them for an answer'];
    // A new draft is written to answer what they asked about the version before it.
    $asked = $isDraft ? $versions->first(fn ($v) => ! $v->isEditable()) : $quotationVersion;
    $asked = $asked?->change_request && (! $isDraft || $asked->isChangeWanted()) ? $asked : null;
    $stillOpen = $isDraft || $quotationVersion->status === Stage::Sent;
@endphp

<div class="dash bk">
    <header class="bk-hero">
        <div class="bk-hero-main">
            @if ($trip->start_date)
                <div class="bk-dates">
                    <div><span class="dep-day">{{ $trip->start_date->format('j') }}</span><span class="dep-month">{{ $trip->start_date->format('M Y') }}</span></div>
                    @if ($trip->end_date && ! $trip->end_date->isSameDay($trip->start_date))
                        <span class="bk-dates-to" aria-label="to">&rarr;</span>
                        <div><span class="dep-day">{{ $trip->end_date->format('j') }}</span><span class="dep-month">{{ $trip->end_date->format('M Y') }}</span></div>
                    @endif
                </div>
            @endif
            <div class="bk-hero-title">
                <div class="bk-badges">
                    <span class="dep-countdown">Quotation {{ $name }}{{ $versions->count() > 1 ? ' of '.$versions->count() : '' }}</span>
                    <x-status-badge :color="$expired ? 'red' : $quotationVersion->status->badgeColor()" :label="$expired ? 'Expired' : $quotationVersion->status->label()" />
                </div>
                <h2>{{ $trip->destination }}</h2>
                <p>
                    <a href="{{ route('customers.show', $customer) }}">{{ $customer->name }}</a>
                    @if ($customer->phone) &middot; <a href="tel:{{ preg_replace('/[^\d+]/', '', $customer->phone) }}">{{ $customer->phone }}</a> @endif
                    @if ($people) &middot; {{ $people }} {{ Str::plural('traveller', $people) }} @endif
                </p>
                <p class="bk-hero-meta">
                    Made {{ $quotationVersion->created_at->format('j M Y') }}
                    @if ($quotationVersion->sent_at) &middot; Sent {{ $quotationVersion->sent_at->format('j M Y') }} @endif
                </p>
            </div>
        </div>
        <div class="bk-actions">
            <a href="{{ route('trips.show', $trip) }}" class="bk-hero-btn">View trip</a>
            @unless ($isDraft) <a href="{{ route('quotation-versions.print', $quotationVersion) }}" target="_blank" class="bk-hero-btn">Print</a> @endunless
            @if ($canRevise)
                <form method="POST" action="{{ route('quotation-versions.new-version', $quotationVersion) }}">
                    @csrf
                    <button type="submit" class="bk-hero-btn">Make a new version</button>
                </form>
            @endif
        </div>
        @if ($trip->enquiry?->notes) <p class="cust-note"><b>They asked</b> {{ $trip->enquiry->notes }}</p> @endif
    </header>

    <x-dash.journey :journey="$journey">
        @if ($waiting)
            <div class="journey-answers">
                @if ($quotationVersion->isChangeWanted())
                    @if ($journey['next']['post'])
                        <form method="POST" action="{{ $journey['next']['url'] }}">
                            @csrf
                            <button type="submit" class="bk-btn is-main">{{ $journey['next']['label'] }}</button>
                        </form>
                    @else
                        <a href="{{ $journey['next']['url'] }}" class="bk-btn is-main">{{ $journey['next']['label'] }}</a>
                    @endif
                @endif
                <form method="POST" action="{{ route('quotation-versions.accept', $quotationVersion) }}"
                      data-confirm="{{ "Mark {$name} as accepted?".($accepted ? " It replaces V{$accepted->version_number}, which they accepted before." : '') }}">
                    @csrf
                    <button type="submit" class="bk-btn is-done">They said yes</button>
                </form>
                <form method="POST" action="{{ route('quotation-versions.reject', $quotationVersion) }}"
                      data-confirm="{{ "Mark {$name} as rejected? This cannot be undone." }}">
                    @csrf
                    <button type="submit" class="bk-btn is-danger">They said no</button>
                </form>
            </div>
        @endif
    </x-dash.journey>

    @if ($asked)
        <section class="dash-panel is-action asked" aria-labelledby="asked-title">
            <x-dash.panel-head id="asked-title" icon="action" :title="'Change asked for'.($isDraft ? ' on V'.$asked->version_number : '')"
                :sub="'Sent by the customer on '.$asked->change_requested_at->format('j M Y')" />
            <div class="fm-body"><p class="asked-words">{{ $asked->change_request }}</p></div>
        </section>
    @endif

    <dl class="cust-stats">
        <div class="{{ $over > 0 ? 'hue-red' : 'hue-green' }}">
            <dt>Price to customer</dt>
            <dd class="{{ $items->isEmpty() ? 'is-text' : '' }}">{{ $items->isEmpty() ? 'Not priced' : number_format($total, 2) }}</dd>
            <dd class="cust-sub">{{ match (true) { $over === null => $budget ? 'Their budget is '.number_format($budget, 0) : 'Budget not known', $over > 0 => number_format($over, 0).' over their budget', default => 'Within their budget of '.number_format($budget, 0) } }}</dd>
        </div>
        <div class="hue-navy">
            <dt>Per person</dt>
            <dd class="{{ $people && $total ? '' : 'is-text' }}">{{ $people && $total ? number_format($total / $people, 2) : 'Not known' }}</dd>
            <dd class="cust-sub">{{ $people ? 'For '.$people.' '.Str::plural('traveller', $people) : 'Number of travellers not set' }}</dd>
        </div>
        <div class="{{ $profit < 0 ? 'hue-red' : 'hue-purple' }}">
            <dt>{{ $profit < 0 ? 'Your loss' : 'Your profit' }}</dt>
            <dd class="{{ $cost === null || $items->isEmpty() ? 'is-text' : '' }}">{{ $cost === null || $items->isEmpty() ? 'Not known' : number_format(abs($profit), 2) }}</dd>
            <dd class="cust-sub">{{ match (true) { $items->isEmpty() => 'Only your team sees this', $cost === null => 'Add your costs to see it', $noCost > 0 => "Cost missing on {$noCost} ".Str::plural('item', $noCost), default => 'After '.number_format($cost, 0).' cost. Hidden from customer' } }}</dd>
        </div>
        <div class="{{ $stillOpen && $daysLeft !== null && $daysLeft < 0 ? 'hue-red' : 'hue-blue' }}">
            <dt>Valid until</dt>
            <dd class="is-text">{{ $valid?->format('j M Y') ?? 'No end date' }}</dd>
            <dd class="cust-sub">{{ match (true) { ! $stillOpen => 'Already decided', ! $valid => 'They can accept any time', $daysLeft < 0 => 'Passed', $daysLeft === 0 => 'Last day today', default => $daysLeft.' '.Str::plural('day', $daysLeft).' left' } }}</dd>
        </div>
    </dl>

    <div class="bk-grid">
        <div class="bk-col">
            <section class="dash-panel is-bookings" id="prices" aria-labelledby="prices-title">
                <x-dash.panel-head id="prices-title" icon="services" title="What is included"
                    :sub="$items->isEmpty() ? null : $items->count().' '.Str::plural('item', $items->count()).($isDraft ? '' : '. Prices are locked')" />
                @if ($items->isEmpty())
                    <p class="dash-none">Nothing added yet. {{ $isDraft ? 'Start with the hotel, transport or a full package.' : '' }}</p>
                @endif
                @foreach ($items as $item)
                    <div class="qt-row">
                        <span class="ix-tag {{ ['hotel' => 'hue-blue', 'transport' => 'hue-amber', 'activity' => 'hue-green', 'food' => 'hue-red', 'package' => 'hue-purple'][$item->category?->value] ?? 'hue-slate' }}">{{ $item->category?->label() ?? 'Item' }}</span>
                        <div class="bk-pay-main">
                            <span class="desk-title">{{ $item->description }}</span>
                            @if ($item->cost !== null) <span class="desk-context">Your cost {{ number_format($item->cost, 2) }}</span> @endif
                        </div>
                        <b class="bk-amount">{{ number_format($item->sell_price, 2) }}</b>
                        @if ($isDraft)
                            <details class="bk-fold" @if (old('line_form') === (string) $item->id) open @endif>
                                <summary class="bk-text-btn" aria-label="Edit {{ $item->description }}">Edit</summary>
                                <form method="POST" action="{{ route('quotation-line-items.update', $item) }}" class="qt-form">
                                    @csrf @method('PATCH')
                                    @include('quotation_versions._item-form', ['key' => $item->id])
                                    <div class="it-form-end">
                                        <button type="submit" class="bk-btn is-main is-small">Save</button>
                                        <button type="submit" form="remove-line-{{ $item->id }}" class="bk-text-btn is-danger">Remove</button>
                                    </div>
                                </form>
                                <form method="POST" id="remove-line-{{ $item->id }}" action="{{ route('quotation-line-items.destroy', $item) }}" data-confirm="Remove this item?">
                                    @csrf @method('DELETE')
                                </form>
                            </details>
                        @endif
                    </div>
                @endforeach
                @if ($items->isNotEmpty())
                    <p class="qt-total"><span>Total</span><b>{{ number_format($total, 2) }}</b></p>
                @endif
                @if ($isDraft)
                    <form method="POST" action="{{ route('quotation-line-items.store', $quotationVersion) }}" class="bk-foot qt-form" autocomplete="off">
                        @csrf
                        @include('quotation_versions._item-form', ['item' => null, 'key' => 'new'])
                        <button type="submit" class="bk-btn is-main">Add item</button>
                    </form>
                @endif
            </section>

            <section class="dash-panel is-neutral" aria-labelledby="terms-title">
                <x-dash.panel-head id="terms-title" icon="checklist" title="Terms" sub="The customer sees these" />
                <div class="fm-body">
                    @if ($isDraft)
                        <form method="POST" action="{{ route('quotation-versions.update', $quotationVersion) }}" class="qt-terms-form">
                            @csrf @method('PATCH')
                            <label class="bk-label is-date">Valid until (optional)
                                <input type="date" name="valid_until" value="{{ old('valid_until', $valid?->format('Y-m-d')) }}" class="bk-input">
                            </label>
                            <label class="bk-label">Terms (optional)
                                <textarea name="terms" rows="4" maxlength="5000" placeholder="e.g. Half in advance, balance 7 days before travel" class="bk-input">{{ old('terms', $quotationVersion->terms) }}</textarea>
                            </label>
                            <button type="submit" class="bk-btn">Save terms</button>
                        </form>
                    @else
                        <p class="qt-terms">{{ $quotationVersion->terms ?: 'No terms were added.' }}</p>
                    @endif
                </div>
            </section>

            {{-- A draft has long forms on this side, so its follow-ups go on the other. --}}
            @unless ($isDraft) @include('follow_ups._panel', $followUpPanel) @endunless
            @if ($activityTotal) <x-dash.activity-log :activities="$activities" :total="$activityTotal" /> @endif
        </div>

        <div class="bk-col">
            @if ($trip->enquiry) <x-enquiry-wishes :enquiry="$trip->enquiry" /> @endif
            @include('quotation_versions._share')
            @include('trips._price', ['viewing' => $quotationVersion->id])
            @if ($isDraft) @include('follow_ups._panel', $followUpPanel) @endif
        </div>
    </div>
</div>
@endsection
