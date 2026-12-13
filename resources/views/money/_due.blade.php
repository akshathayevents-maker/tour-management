{{-- What payment plans say should have arrived, or will within a week. --}}
<div class="dash bk money-due">
    <section class="dash-panel {{ $due['lateCount'] > 0 ? 'is-late' : 'is-money' }}" aria-labelledby="due-title">
        <x-dash.panel-head id="due-title" icon="calendar" title="Customer payments due"
            :sub="$due['total'] > $due['rows']->count() ? 'Showing the '.$due['rows']->count().' earliest of '.$due['total'].' bookings' : 'From the payment plans on your bookings'" />

        @if ($due['total'] > 0)
            <div class="bk-sums is-two">
                <div><span>Late</span><b class="{{ $due['late'] > 0 ? 'is-open' : '' }}">{{ number_format($due['late'], 0) }}</b><span>{{ $due['lateCount'] }} {{ Str::plural('booking', $due['lateCount']) }}</span></div>
                <div><span>Due in the next {{ \App\Services\PaymentDueService::SOON_DAYS }} days</span><b>{{ number_format($due['soon'], 0) }}</b><span>{{ $due['soonCount'] }} {{ Str::plural('booking', $due['soonCount']) }}</span></div>
            </div>
            <ul class="plan-list money-due-list">
                @foreach ($due['rows'] as $booking)
                    @php
                        $next = $booking->nextPaymentDue();
                        $when = $next['instalment']->due_on;
                        $reminder = \App\Support\WhatsApp::paymentReminder($booking, $next);
                    @endphp
                    <li class="plan-row">
                        <span class="ix-tag hue-{{ ['late' => 'red', 'today' => 'amber'][$next['state']] ?? 'blue' }}">{{ ['late' => 'Late', 'today' => 'Due today'][$next['state']] ?? 'Due soon' }}</span>
                        <span class="bk-pay-main">
                            <a href="{{ route('bookings.show', $booking) }}" class="desk-title">{{ $booking->customer->name }}, {{ $booking->trip->destination }}</a>
                            <span class="desk-context">{{ $next['instalment']->label ?: 'Payment' }}, {{ $when->format('j M Y') }}</span>
                        </span>
                        <b class="bk-amount">{{ number_format($next['open'], 2) }}</b>
                        @if ($reminder) <a href="{{ $reminder }}" target="_blank" rel="noopener" class="bk-btn is-small">Remind on WhatsApp</a> @endif
                    </li>
                @endforeach
            </ul>
        @else
            <p class="dash-none">Nothing is late or due in the next {{ \App\Services\PaymentDueService::SOON_DAYS }} days.</p>
        @endif

        @if ($due['unplanned'] > 0)
            <p class="money-due-foot">{{ $due['unplanned'] }} {{ Str::plural('booking', $due['unplanned']) }} with money owed {{ $due['unplanned'] === 1 ? 'has' : 'have' }} no due dates, so {{ $due['unplanned'] === 1 ? 'it is' : 'they are' }} not counted here.
                <a href="{{ route('bookings.index', ['status' => 'confirmed', 'balance' => 'outstanding']) }}" class="dash-link">See bookings with a balance</a></p>
        @endif
    </section>
</div>
