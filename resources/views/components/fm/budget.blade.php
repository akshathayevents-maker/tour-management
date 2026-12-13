{{-- `people` lists the fields that together make up the group size. --}}
@props(['people', 'value' => null])

<x-fm.field name="budget" label="Total budget" :value="$value" type="number" inputmode="decimal" min="0" step="0.01" placeholder="e.g. 150000" data-fm-money="{{ $people }}">
    <p class="fm-note" data-fm-money-note aria-live="polite" hidden></p>
</x-fm.field>
