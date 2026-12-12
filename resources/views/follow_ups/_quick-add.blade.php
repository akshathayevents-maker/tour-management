{{-- Reusable quick-add: drop into any entity's page with subjectType/subjectId set. --}}
<form method="POST" action="{{ route('follow-ups.store') }}" class="mb-3 p-3 rounded-lg space-y-2" style="background: #F8F7F3; border: 1px solid #E7E2D6;">
    @csrf
    <input type="hidden" name="subject_type" value="{{ $subjectType }}">
    <input type="hidden" name="subject_id" value="{{ $subjectId }}">

    <p class="text-[11px] font-semibold uppercase tracking-wide" style="color: #172342;">Schedule a follow-up</p>

    <div class="flex gap-2">
        <input type="datetime-local" name="due_at" required
               class="flex-1 min-w-0 rounded-md text-sm" style="border-color: #E7E2D6;">
        <button type="submit" class="shrink-0 rounded-md text-white text-sm font-medium px-3.5 py-1.5" style="background: #D98262;">
            Schedule
        </button>
    </div>
    <input type="text" name="reason" placeholder="Reason — e.g. confirm travel dates"
           class="w-full rounded-md text-sm" style="border-color: #E7E2D6;">
</form>
