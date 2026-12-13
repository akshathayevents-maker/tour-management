{{--
    Pending follow-ups of one record, with a form to add more.
    Expects $subjectType, $subjectId, $followUps (capped), $followUpTotal.
    $hideSubject drops the name and phone when the page is already about them.
--}}
<section class="dash-panel is-later" id="followups" aria-labelledby="fu-title">
    <x-dash.panel-head id="fu-title" icon="calendar" title="Follow-ups"
        :sub="$followUpTotal ? ($followUpTotal > $followUps->count() ? 'Showing '.$followUps->count().' of '.$followUpTotal.' waiting' : $followUpTotal.' waiting') : null" />
    @if ($followUps->isEmpty())
        <p class="dash-none">Nothing to follow up.</p>
    @else
        <div class="cust-fu">
            @foreach ($followUps as $followUp)
                @include('follow_ups._row', ['urgency' => $followUp->isOverdue() ? 'overdue' : ($followUp->due_at->isToday() ? 'today' : 'upcoming')])
            @endforeach
        </div>
    @endif
    <details class="bk-fold bk-foot" @if ($errors->hasAny(['due_at', 'reason'])) open @endif>
        <summary class="bk-btn is-small">+ Add a follow-up</summary>
        <form method="POST" action="{{ route('follow-ups.store') }}" class="cust-fu-form">
            @csrf
            <input type="hidden" name="subject_type" value="{{ $subjectType }}">
            <input type="hidden" name="subject_id" value="{{ $subjectId }}">
            <label class="bk-label">When
                <input type="datetime-local" name="due_at" value="{{ old('due_at') }}" required class="bk-input">
            </label>
            <label class="bk-label">What about (optional)
                <input name="reason" value="{{ old('reason') }}" maxlength="255" placeholder="{{ $placeholder ?? 'e.g. Ask if they liked the plan' }}" class="bk-input">
            </label>
            <button type="submit" class="bk-btn is-main">Save follow-up</button>
        </form>
    </details>
</section>
