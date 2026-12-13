{{-- Dates this supplier said no to. Expects $supplier, $notes (capped), $noteTotal, $today. --}}
@php
    $day = fn (string $key) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) request($key)) ? request($key) : null;
@endphp
<div class="dash dash-embed bk mb-6" id="not-available">
    <section class="dash-panel is-action" aria-labelledby="na-panel-title">
        <x-dash.panel-head id="na-panel-title" icon="calendar" title="Not available"
            sub="Called them and they said no? Note the dates here. No need to record when they are free.">
            @if ($today['notice']) <span class="ix-tag hue-red">Today</span> @endif
        </x-dash.panel-head>

        <div class="na-split">
            <form method="POST" action="{{ route('supplier-availabilities.store', $supplier) }}" class="na-form" data-na-form>
                @csrf
                @include('suppliers._not_available_fields', ['starts' => $day('from'), 'ends' => $day('to')])
                @foreach (['starts_on', 'ends_on', 'reason'] as $field)
                    @error($field) <p class="fm-error">{{ $message }}</p> @enderror
                @endforeach
                <div class="bk-form-end">
                    <button type="submit" class="bk-btn is-main" data-busy-text="Saving…">Mark not available</button>
                </div>
            </form>

            <div class="na-list">
                @forelse ($notes as $note)
                    @php $isNo = $note->type === \App\Enums\SupplierAvailabilityType::Unavailable; @endphp
                    <div class="na-row">
                        <div class="bk-pay-main">
                            <span class="desk-title">{{ $note->datesLabel() }}</span>
                            <span class="desk-relative">{{ $note->reason ?: ($isNo ? 'No reason given' : 'Said they are free') }}</span>
                            <span class="desk-context">{{ $note->notedLabel() }}</span>
                        </div>
                        <form method="POST" action="{{ route('supplier-availabilities.destroy', $note) }}">
                            @csrf @method('DELETE')
                            <button type="submit" class="bk-btn is-small" data-busy-text="Saving…"
                                    aria-label="{{ $isNo ? 'Available again' : 'Remove note' }}, {{ $note->datesLabel() }}">{{ $isNo ? 'Available again' : 'Remove note' }}</button>
                        </form>
                    </div>
                @empty
                    <p class="dash-none">No dates marked. Bookings go ahead as usual.</p>
                @endforelse
                @if ($noteTotal > $notes->count())
                    <p class="bk-foot">Showing the next {{ $notes->count() }} of {{ number_format($noteTotal) }}.</p>
                @endif
            </div>
        </div>
    </section>
</div>
