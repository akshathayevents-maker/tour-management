{{-- Agreed due dates. Paid or not is worked out from the payments received. --}}
@php
    $plan = $booking->paymentPlan();
    $planned = (float) $booking->instalments->sum('amount');
    $unplanned = round($chargedTotal - $planned, 2);
    $planFailed = collect($errors->keys())->contains(fn ($key) => str_starts_with($key, 'instalments'));
    $number = $booking->customer->whatsapp ?: $booking->customer->phone;

    // Two weeks before travel is the usual cut-off; never suggest a past day.
    $balanceDue = $trip->start_date?->copy()->subDays(14)->max(now()->startOfDay())->format('Y-m-d') ?? '';
    $today = now()->format('Y-m-d');
    $split = fn (int $percent) => [
        ['Advance', number_format(round($chargedTotal * $percent / 100, 2), 2, '.', ''), $today],
        ['Balance', number_format($chargedTotal - round($chargedTotal * $percent / 100, 2), 2, '.', ''), $balanceDue],
    ];
    $presets = [
        '30% now, rest later' => $split(30),
        '50% now, rest later' => $split(50),
        'All at once' => [['Full payment', number_format($chargedTotal, 2, '.', ''), $today]],
    ];

    $rows = $planFailed
        ? collect(old('instalments', []))->map(fn ($row) => [$row['label'] ?? '', $row['amount'] ?? '', $row['due_on'] ?? ''])
        : $booking->instalments->toBase()->map(fn ($row) => [$row->label, $row->amount, $row->due_on->format('Y-m-d')]);
    $rows = $rows->values()->pad(max(2, $rows->count()), ['', '', '']);
@endphp

<div class="plan">
    <div class="plan-head">
        <h4>Payment plan</h4>
        @if ($plan->isEmpty()) <p>No due dates agreed yet, so nobody is reminded when money is late.</p> @endif
    </div>

    @if ($plan->isNotEmpty())
        <ul class="plan-list">
            @foreach ($plan as $row)
                @php
                    $due = $row['instalment'];
                    [$hue, $state] = match ($row['state']) {
                        'paid' => ['green', 'Paid'],
                        'late' => ['red', 'Late'],
                        'today' => ['amber', 'Due today'],
                        default => ['blue', ($days = (int) now()->startOfDay()->diffInDays($due->due_on)) === 1 ? 'Tomorrow' : "In {$days} days"],
                    };
                    $reminder = $row['open'] > 0 && $booking->status !== \App\Enums\BookingStatus::Cancelled ? \App\Support\WhatsApp::paymentReminder($booking, $row) : null;
                @endphp
                <li class="plan-row">
                    <span class="ix-tag hue-{{ $hue }}">{{ $state }}</span>
                    <span class="bk-pay-main">
                        <span class="desk-title">{{ $due->label ?: 'Payment '.$loop->iteration }}</span>
                        <span class="desk-context">
                            {{ $due->due_on->format('D, j M Y') }}@if ($row['open'] > 0 && $row['open'] < (float) $due->amount), {{ number_format($row['open'], 2) }} still to pay @endif
                        </span>
                    </span>
                    <b class="bk-amount">{{ number_format($due->amount, 2) }}</b>
                    @if ($reminder) <a href="{{ $reminder }}" target="_blank" rel="noopener" class="bk-btn is-small">Remind on WhatsApp</a> @endif
                </li>
            @endforeach
        </ul>
        @if ($unplanned > 0)
            <p class="fm-warn plan-warn">{{ number_format($unplanned, 2) }} of the booking total has no due date. Edit the plan to add it.</p>
        @elseif ($unplanned < 0)
            <p class="fm-warn plan-warn">The plan asks for {{ number_format(-$unplanned, 2) }} more than the booking total. Edit the plan to correct it.</p>
        @endif
    @endif

    @if ($isConfirmed)
        <details class="bk-fold bk-foot" @if ($planFailed) open @endif>
            <summary class="bk-btn {{ $plan->isEmpty() ? 'is-main' : '' }}">{{ $plan->isEmpty() ? 'Set due dates' : 'Edit plan' }}</summary>
            <form method="POST" action="{{ route('payment-plan.update', $booking) }}" class="plan-form" data-plan data-total="{{ $chargedTotal }}">
                @csrf
                @method('PUT')
                <div class="fm-chips" role="group" aria-label="Common plans" data-plan-presets hidden>
                    @foreach ($presets as $label => $values)
                        <button type="button" class="fm-chip" data-plan-preset='@json($values)'>{{ $label }}</button>
                    @endforeach
                </div>
                <div data-plan-rows>
                    @foreach ($rows as $i => $row)
                        @include('bookings._payment_plan_row', ['i' => $i, 'row' => $row])
                    @endforeach
                </div>
                <template data-plan-template>@include('bookings._payment_plan_row', ['i' => '__i__', 'row' => ['', '', '']])</template>
                @foreach (array_unique($planFailed ? collect($errors->getMessages())->filter(fn ($messages, $key) => str_starts_with($key, 'instalments'))->flatten()->all() : []) as $message)
                    <p class="fm-error">{{ $message }}</p>
                @endforeach
                <p class="fm-note" data-plan-sum aria-live="polite"></p>
                <div class="bk-form-end">
                    <button type="submit" class="bk-btn is-main">Save plan</button>
                    <button type="button" class="bk-btn" data-plan-add hidden>Add another date</button>
                </div>
            </form>
        </details>
    @endif
</div>
