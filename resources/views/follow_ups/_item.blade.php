@php
    $overdue = $followUp->isOverdue();
    $isPending = $followUp->status === \App\Enums\FollowUpStatus::Pending;
    $isCompleted = $followUp->status === \App\Enums\FollowUpStatus::Completed;
    $isCancelled = $followUp->status === \App\Enums\FollowUpStatus::Cancelled;

    $dotColor = match (true) {
        $isCompleted => '#16A36A',
        $isCancelled => '#9AA3C2',
        $overdue => '#D99A28',
        default => '#718096',
    };

    $when = $isPending
        ? $followUp->due_at->diffForHumans()
        : ($followUp->completed_at?->diffForHumans() ?? $followUp->due_at->diffForHumans());
@endphp
<div class="flex items-start gap-3 py-3 border-b last:border-0 text-sm" style="border-color: #E7E2D6;">
    <span class="mt-1.5 h-2 w-2 rounded-full shrink-0" style="background: {{ $dotColor }};"></span>

    <div class="min-w-0 flex-1">
        @if (! isset($hideSubject))
            <a href="{{ $followUp->subjectUrl() }}" class="font-medium hover:underline truncate block" style="color: #172342;">
                {{ $followUp->subjectLabel() }}
            </a>
        @endif

        <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 mt-0.5">
            <span class="text-xs font-medium" style="color: {{ $overdue ? '#B45309' : '#172342' }};">
                {{ $isPending ? 'Due' : ($isCompleted ? 'Completed' : 'Cancelled') }} {{ $when }}
            </span>
            @if ($overdue)
                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide" style="background: #FBEAE3; color: #B45309;">
                    Overdue
                </span>
            @elseif ($isCompleted)
                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide" style="background: #E3F5EE; color: #16A36A;">
                    Done
                </span>
            @elseif ($isCancelled)
                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide" style="background: #F1F2F5; color: #718096;">
                    Cancelled
                </span>
            @endif
        </div>

        <p class="text-xs mt-1" style="color: #718096;">
            {{ $followUp->due_at->format('d M Y, g:i A') }}
        </p>

        @if ($followUp->reason)
            <p class="text-xs mt-1 rounded-md px-2 py-1" style="background: #F8F7F3; color: #172342;">
                {{ $followUp->reason }}
            </p>
        @endif
    </div>

    @if ($isPending)
        <div class="shrink-0 flex flex-col items-end gap-1.5">
            <form method="POST" action="{{ route('follow-ups.complete', $followUp) }}">
                @csrf @method('PATCH')
                <button class="text-xs font-medium rounded-md px-2.5 py-1 border" style="color: #16A36A; border-color: #16A36A; background: #fff;">
                    Mark done
                </button>
            </form>
            <div class="flex items-center gap-1.5">
                <details class="relative">
                    <summary class="list-none cursor-pointer text-[11px] font-medium" style="color: #718096;">Reschedule</summary>
                    <form method="POST" action="{{ route('follow-ups.reschedule', $followUp) }}"
                          class="absolute right-0 mt-1 w-64 rounded-md shadow-lg border p-3 z-10 space-y-2 bg-white" style="border-color: #E7E2D6;">
                        @csrf @method('PATCH')
                        <label class="block text-[11px] font-medium" style="color: #172342;">New date &amp; time</label>
                        <input type="datetime-local" name="due_at" required
                               value="{{ $followUp->due_at->format('Y-m-d\TH:i') }}"
                               class="block w-full rounded-md text-xs" style="border-color: #E7E2D6;">
                        <button type="submit" class="w-full rounded-md text-white text-xs font-medium px-3 py-1.5" style="background: #D98262;">
                            Save new date
                        </button>
                    </form>
                </details>
                <span style="color: #E7E2D6;">&middot;</span>
                <form method="POST" action="{{ route('follow-ups.cancel', $followUp) }}"
                      onsubmit="return confirm('Cancel this follow-up?');">
                    @csrf @method('PATCH')
                    <button class="text-[11px] font-medium" style="color: #B45309;">Cancel</button>
                </form>
            </div>
        </div>
    @endif
</div>
