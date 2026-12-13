{{-- Send the customer their own read-only quotation. --}}
@php
    use App\Enums\QuotationVersionStatus as Stage;

    $isDraft = $quotationVersion->status === Stage::Draft;
    $canShare = in_array($quotationVersion->status, [Stage::Draft, Stage::Sent, Stage::Accepted], true) && ! $quotationVersion->isExpired();
    $link = $quotationVersion->share_token ? route('quotations.public', $quotationVersion->share_token) : null;
    $message = "Hello {$trip->customer->name}, here is your quotation for {$trip->destination} from {$quotationVersion->quotation->company->name}."
        .($quotationVersion->valid_until ? " It is valid until {$quotationVersion->valid_until->format('j M Y')}." : '');
    $hasItems = $quotationVersion->lineItems->isNotEmpty();
@endphp

@if ($canShare || $link)
    <section class="dash bk dash-embed share" aria-labelledby="share-title">
        <div class="dash-panel is-money">
            <x-dash.panel-head id="share-title" icon="suppliers" title="Share with customer" />
            <div class="fm-body">
                <x-share-box :action="$canShare ? route('quotation-versions.share', $quotationVersion) : null" :customer="$trip->customer"
                    :message="$message" what="quotation" :button="$isDraft ? 'Finalise and open WhatsApp' : 'Open WhatsApp'"
                    :disabled="$isDraft && ! $hasItems" :link="$link" :unshare="route('quotation-versions.unshare', $quotationVersion)">
                    <p class="fm-note">
                        @if (! $isDraft) WhatsApp opens with everything typed in. You press send there.
                        @elseif ($hasItems) This locks the prices. To change them later, create a revision.
                        @else Add at least one line item first.
                        @endif
                    </p>
                </x-share-box>
            </div>
        </div>
    </section>
@endif
