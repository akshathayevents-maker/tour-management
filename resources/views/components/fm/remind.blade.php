{{-- Saves a normal follow-up together with the new record. --}}
<x-fm.field name="follow_up_on" label="Remind me on" type="date" min="{{ now()->addDay()->format('Y-m-d') }}" wide>
    <x-fm.chips for="follow_up_on" label="Reminder date" :options="[
        now()->addDay()->format('Y-m-d') => 'Tomorrow',
        now()->addDays(3)->format('Y-m-d') => 'In 3 days',
        now()->addWeek()->format('Y-m-d') => 'In a week',
        now()->addWeeks(2)->format('Y-m-d') => 'In 2 weeks',
    ]" />
    <p class="fm-note">Appears in Follow-ups at 10:00 AM that day.</p>
</x-fm.field>
