{{-- What the customer asked for, read from the enquiry so there is one place to change it. Needs `hotels` loaded. --}}
@props(['enquiry'])
@php $wishes = ['Travellers' => $enquiry->peopleLabel(), ...$enquiry->wishes()]; @endphp

<section class="dash-panel is-opportunities" aria-labelledby="wishes-title">
    <x-dash.panel-head id="wishes-title" icon="opportunities" title="What they asked for" sub="From their enquiry">
        <a href="{{ route('enquiries.edit', $enquiry) }}" class="dash-link">Change</a>
    </x-dash.panel-head>
    @if (array_filter($wishes))
        <dl class="want-facts">
            @foreach ($wishes as $label => $value)
                <div class="{{ $value ? '' : 'is-missing' }}">
                    <dt>{{ $label }}</dt>
                    <dd>{{ $value ? Str::ucfirst($value) : 'Not noted' }}</dd>
                </div>
            @endforeach
        </dl>
    @else
        <p class="dash-none">No hotel, rooms, meals or transport noted yet.</p>
    @endif
</section>
