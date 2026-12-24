{{-- One pending follow-up. Expects $followUp and $urgency ('overdue'|'today'|'upcoming'). Optional $hideSubject when the page is already about that person. --}}
@php
    $subject = $followUp->followupable;
    [$kind, $hue] = match (true) {
        $subject instanceof \App\Models\Lead => ['Lead', 'blue'],
        $subject instanceof \App\Models\Enquiry => ['Enquiry', 'amber'],
        $subject instanceof \App\Models\Trip => ['Trip', 'navy'],
        $subject instanceof \App\Models\Customer => ['Customer', 'green'],
        $subject instanceof \App\Models\Contact => ['Contact', 'purple'],
        default => ['Removed record', 'slate'],
    };
    $person = $subject instanceof \App\Models\Enquiry || $subject instanceof \App\Models\Trip ? $subject->customer : $subject;
    $destination = $subject instanceof \App\Models\Customer || $subject instanceof \App\Models\Contact ? null : $subject?->destination;
    $tomorrow = $followUp->due_at->copy()->setDateFrom(now()->addDay());
@endphp

<article class="fu-row">
    <div class="fu-when">
        @if ($urgency === 'overdue')
            <b>{{ $followUp->due_at->diffForHumans(null, true) }}</b><span>late</span>
        @elseif ($urgency === 'today')
            <b>{{ $followUp->due_at->format('g:i A') }}</b><span>today</span>
        @else
            <b>{{ $followUp->due_at->format('D j M') }}</b><span>{{ $followUp->due_at->format('g:i A') }}</span>
        @endif
    </div>

    <div class="fu-main">
        @unless ($hideSubject ?? false)
        <div class="fu-top">
            <span class="ix-tag hue-{{ $hue }}">{{ $kind }}</span>
            <a href="{{ $followUp->subjectUrl() }}" class="desk-title">{{ $person->name ?? 'Unknown' }}</a>
            @if ($destination) <span class="desk-hint">{{ Str::ucfirst($destination) }}</span> @endif
        </div>
        @endunless
        <p class="fu-reason">{{ $followUp->reason ?: 'No reason noted' }}</p>
        @if ($subject && isset($staff)) <x-ix.owned :record="$subject" :staff="$staff" /> @endif
        @if ($followUp->notes) <p class="desk-context">{{ Str::limit($followUp->notes, 160) }}</p> @endif
    </div>

    @if ($person?->phone && ! ($hideSubject ?? false))
        <a href="tel:{{ preg_replace('/[^\d+]/', '', $person->phone) }}" class="bk-btn is-small">Call {{ $person->phone }}</a>
    @endif

    @can('update', $followUp)
        <form method="POST" action="{{ route('follow-ups.complete', $followUp) }}">
            @csrf @method('PATCH')
            <button class="bk-btn is-small is-done">Mark done</button>
        </form>

        <details class="bk-fold">
            <summary class="bk-btn is-small">Reschedule</summary>
            <form method="POST" action="{{ route('follow-ups.reschedule', $followUp) }}" class="bk-form">
                @csrf @method('PATCH')
                <label class="bk-label">New date and time
                    <input type="datetime-local" name="due_at" required value="{{ $followUp->due_at->format('Y-m-d\TH:i') }}" class="bk-input">
                </label>
                <label class="bk-label is-span">Notes (optional)
                    <input type="text" name="notes" value="{{ $followUp->notes }}" class="bk-input">
                </label>
                <div class="bk-form-end">
                    <button class="bk-btn is-main is-small">Save new time</button>
                    <button class="bk-btn is-small" data-set-name="due_at" data-set-value="{{ $tomorrow->format('Y-m-d\TH:i') }}">Move to tomorrow, {{ $tomorrow->format('g:i A') }}</button>
                </div>
            </form>
        </details>

        <form method="POST" action="{{ route('follow-ups.cancel', $followUp) }}"
              data-confirm="Cancel this follow-up? It will no longer appear as pending.">
            @csrf @method('PATCH')
            <button class="bk-btn is-small is-danger">Cancel</button>
        </form>
    @endcan
</article>
