{{-- The new and edit pages of a template. Expects $destinations; $template (days.items loaded) is set when editing. --}}
@php
    $template ??= null;
    // After a failed save, show what was typed, not what is stored.
    $days = session()->hasOldInput() ? (array) old('days', []) : $template?->days->map(fn ($day) => [
        'notes' => $day->notes,
        'items' => $day->items->map(fn ($item) => [
            'title' => $item->title,
            'time' => $item->time ? \Illuminate\Support\Carbon::parse($item->time)->format('H:i') : null,
            'notes' => $item->notes,
        ])->all(),
    ])->all();
    $days = $days ?: [['items' => [[]]]];
@endphp

<x-fm.form :title="$template ? 'Edit template' : 'New itinerary template'" :action="$template ? route('itinerary-templates.update', $template) : route('itinerary-templates.store')" :method="$template ? 'PATCH' : null"
    :back="$template ? route('itinerary-templates.show', $template) : route('itinerary-templates.index')" :back-label="$template ? 'Back to template' : 'All templates'" :submit="$template ? 'Save changes' : 'Create template'"
    :summary="['name' => 'Name', 'destination' => 'Destination', 'plan_days' => 'Length', 'plan_items' => 'Activities']">
    <x-slot:intro>{{ $template ? "Changing {$template->name}. Trips that already use it stay as they are." : 'Write the plan once, then copy it into any trip to this place.' }}</x-slot:intro>

    <x-fm.panel tone="is-opportunities" icon="departures" title="About this plan">
        <div class="fm-grid">
            <x-fm.field name="name" label="Template name" required :value="$template?->name" :autofocus="! $template" autocomplete="off" maxlength="255" placeholder="e.g. Relaxed 3 days" />
            <x-fm.field name="destination" label="Destination" required :value="$template?->destination" :list="$destinations" autocomplete="off" maxlength="255" placeholder="Where is this plan for?">
                @if ($destinations->isNotEmpty())
                    <x-fm.chips for="destination" label="Your popular destinations" :options="$destinations->take(4)->mapWithKeys(fn ($place) => [$place => $place])" />
                @endif
            </x-fm.field>
            <x-fm.field name="description" label="Short description (optional)" type="textarea" wide :value="$template?->description" maxlength="2000" placeholder="Who it suits, the pace, what makes it special" />
            <div class="fm-field is-wide">
                <input type="hidden" name="is_active" value="0">
                <label class="fm-check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $template?->is_active ?? true))> Ready to use in trips</label>
            </div>
        </div>
    </x-fm.panel>

    <div data-tpl>
        <x-fm.panel tone="is-invoices" icon="checklist" title="Day by day" sub="Time and note are optional. Press Enter in an activity to add the next one.">
            <x-fm.error name="days" />
            <div data-tpl-days>
                @foreach ($days as $d => $day)
                    @include('itinerary_templates._form_day', ['d' => $d, 'day' => (array) $day, 'number' => $loop->iteration])
                @endforeach
            </div>
            <button type="button" class="bk-btn tpl-add" data-tpl-add-day>+ Add day</button>
            <template data-tpl-day-blank>@include('itinerary_templates._form_day', ['d' => 999, 'day' => ['items' => [[]]], 'number' => 1])</template>
            <template data-tpl-item-blank>@include('itinerary_templates._form_item', ['d' => 999, 'i' => 0, 'item' => []])</template>
        </x-fm.panel>
    </div>
</x-fm.form>
