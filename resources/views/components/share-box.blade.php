{{-- Sends the customer a private link through the staff member's own WhatsApp.
     Leave `action` out when there is nothing to send but a link still exists. --}}
@props(['action' => null, 'customer', 'message', 'button' => 'Open WhatsApp', 'disabled' => false, 'what', 'link' => null, 'unshare'])
@php
    // Two of these can be on one page: only the one that failed gets its text back.
    $typed = fn (string $field, ?string $default) => old('share_what') === $what ? old($field, $default) : $default;
    $host = request()->getHost();
    $isLocal = in_array($host, ['localhost', '127.0.0.1', '::1'], true) || str_ends_with($host, '.test');
@endphp

@if ($action)
    <form method="POST" action="{{ $action }}" target="_blank" data-no-busy data-share-form class="share-form">
        @csrf
        <input type="hidden" name="share_what" value="{{ $what }}">
        <label class="bk-label">Customer's WhatsApp number
            <input name="phone" type="tel" inputmode="tel" required maxlength="30" value="{{ $typed('phone', $customer->whatsapp ?: $customer->phone) }}" class="bk-input">
        </label>
        <p class="fm-note">Numbers without a country code use +{{ config('services.whatsapp.dial_code') }}.</p>
        <label class="bk-label">Message
            <textarea name="message" rows="6" required maxlength="1000" class="bk-input share-message">{{ $typed('message', $message) }}</textarea>
        </label>
        <p class="fm-note">The {{ $what }} link is added below your message.</p>
        <button type="submit" class="bk-btn is-main share-send" @disabled($disabled)>{{ $button }}</button>
        {{ $slot }}
    </form>
@endif

@if ($link)
    <div class="share-link">
        <label class="bk-label">Customer link
            <input type="text" readonly value="{{ $link }}" class="bk-input" data-copy-source onfocus="this.select()">
        </label>
        <div class="share-link-actions">
            <button type="button" class="bk-btn is-small" data-copy-link>Copy link</button>
            <a href="{{ $link }}" target="_blank" rel="noopener" class="bk-btn is-small">See what they see</a>
            <form method="POST" action="{{ $unshare }}" onsubmit="return confirm('Turn this link off? The customer will no longer be able to open it.');">
                @csrf
                @method('DELETE')
                <button type="submit" class="bk-text-btn is-danger">Turn off link</button>
            </form>
        </div>
    </div>
@endif

@if ($isLocal && ($action || $link))
    <p class="fm-warn">This app is running on your own computer, so customers cannot open the link yet. It will work once the app is on a public web address.</p>
@endif
