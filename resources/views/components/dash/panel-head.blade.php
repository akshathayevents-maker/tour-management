@props(['id', 'title', 'sub' => null, 'icon', 'step' => null, 'tag' => null])

@php
    $paths = [
        'clear' => 'm8 12.5 2.7 2.7L16 9.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
        'people' => 'M9 11.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm-6 8c0-3 2.7-5 6-5s6 2 6 5M16 5a3.2 3.2 0 0 1 0 6.2M17.5 14.8c2.1.6 3.5 2.3 3.5 4.7',
        'calendar' => 'M4 6.5h16v13.5H4V6.500ZM4 10.5h16M8.500 4v4M15.500 4v4',
        'action' => 'M12 9v4m0 3.5h.01M10.3 4.3 2.6 17.6A2 2 0 0 0 4.3 20.5h15.4a2 2 0 0 0 1.7-2.9L13.7 4.3a2 2 0 0 0-3.4 0Z',
        'departures' => 'M10.5 13.5 3 11l1.5-1.5 7 .5 4.8-4.8a1.9 1.9 0 0 1 2.7 2.7L14.2 12.7l.5 7L13.2 21.2l-2.7-7.7Zm0 0L6.5 17.5',
        'opportunities' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm0-4.5a4.5 4.5 0 1 0 0-9 4.5 4.5 0 0 0 0 9ZM12 12h.01',
        'bookings' => 'M7 3.5h10a1.5 1.5 0 0 1 1.5 1.5v15.5L15.3 18.5 12 20.5l-3.3-2-3.2 2V5A1.5 1.5 0 0 1 7 3.5ZM9 8.5h6M9 12.5h6',
        'services' => 'M4 8.5h16v11H4v-11ZM8.5 8.5V6A1.5 1.5 0 0 1 10 4.5h4A1.5 1.5 0 0 1 15.5 6v2.5M4 13.5h16',
        'payments' => 'M12 4v11m0 0 4-4m-4 4-4-4M4.5 16v3.5h15V16',
        'suppliers' => 'M12 15V4m0 0 4 4m-4-4L8 8M4.5 16v3.5h15V16',
        'checklist' => 'm4 6.5 1.5 1.5L8 5.5m-4 7L5.5 14 8 11.5m-4 7L5.5 20 8 17.5M11.5 7H20m-8.5 6H20m-8.5 6H20',
        'activity' => 'M12 7v5l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
    ];
@endphp

<header class="panel-head">
    @if ($step) <span class="panel-step" aria-hidden="true">{{ $step }}</span> @endif
    <svg class="panel-icon {{ $step ? 'is-beside' : '' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $paths[$icon] }}" /></svg>
    <div class="panel-titles">
        <h3 id="{{ $id }}">{{ $title }} @if ($tag) <span class="panel-tag">{{ $tag }}</span> @endif</h3>
        @if ($sub) <p>{{ $sub }}</p> @endif
    </div>
    <div class="panel-links">{{ $slot }}</div>
</header>
