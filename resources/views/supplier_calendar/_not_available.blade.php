{{-- A supplier who said no. Only the name is struck: our own bookings there still stand. Expects $event, $large.
     Large is a link of its own; in a calendar box the whole box is the link. --}}
@php
    $held = $event['held'] ?? null;
    $bookings = $held ? $held['total'].' '.Str::plural('booking', $held['total']) : null;
    $open = $held['unconfirmed'] ?? 0;
    $long = match (true) {
        $held === null => 'No new bookings on this date.',
        $open === 0 => "No new bookings on this date. You already have {$bookings} here, all confirmed.",
        default => "No new bookings on this date. You already have {$bookings} here, {$open} not confirmed yet. Check with them.",
    };
@endphp
<{{ $large ? 'a' : 'div' }} @if ($large) href="{{ $event['url'] }}" @endif class="cal-no {{ $large ? 'is-large' : '' }}">
    <s class="cal-no-name">{{ $event['title'] }}</s>
    <span class="cal-no-tag">{{ $event['subtitle'] }}</span>
    @if ($large)
        <span class="cal-no-held {{ $open ? 'is-open' : '' }}">{{ $long }}</span>
    @elseif ($held)
        <span class="cal-no-held {{ $open ? 'is-open' : '' }}">You have {{ $bookings }}{{ $open ? ", {$open} not confirmed" : '' }}</span>
    @endif
</{{ $large ? 'a' : 'div' }}>
