{{-- Send the customer their own read-only quotation. --}}
@php
    use App\Enums\QuotationVersionStatus as Stage;

    $isDraft = $quotationVersion->status === Stage::Draft;
    $canShare = in_array($quotationVersion->status, [Stage::Draft, Stage::Sent, Stage::Accepted], true) && ! $quotationVersion->isExpired();
    $link = $quotationVersion->share_token ? route('quotations.public', $quotationVersion->share_token) : null;
    $message = "Hello {$trip->customer->name}, here is your quotation for {$trip->destination} from {$quotationVersion->quotation->company->name}."
        .($quotationVersion->valid_until ? " It is valid until {$quotationVersion->valid_until->format('j M Y')}." : '');
    if ($quotationVersion->status !== Stage::Accepted) {
        $message .= ' Open the link to accept it or ask for a change.';
    }
    $hasItems = $quotationVersion->lineItems->isNotEmpty();
@endphp

@if ($canShare || $link)
    <section class="dash-panel is-later share" id="share" aria-labelledby="share-title">
        <x-dash.panel-head id="share-title" icon="suppliers" title="Send to customer" />
        <div class="fm-body">
            <x-share-box :action="$canShare ? route('quotation-versions.share', $quotationVersion) : null" :customer="$trip->customer"
                :message="$message" what="quotation" :button="$isDraft ? 'Finalise and open WhatsApp' : 'Open WhatsApp'"
                :disabled="$isDraft && ! $hasItems" :link="$link" :unshare="route('quotation-versions.unshare', $quotationVersion)">
                <p class="fm-note">
                    @if (! $isDraft) WhatsApp opens with everything typed in. You press send there.
                    @elseif ($hasItems) This locks the prices. To change them later, make a new version.
                    @else Add at least one price first.
                    @endif
                </p>
            </x-share-box>
        </div>
    </section>
@endif
