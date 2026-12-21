{{-- How far a record has come, and the one thing to do next. Expects a result of App\Services\TripJourneyService.
     The slot replaces the button when there is more than one answer. --}}
@props(['journey'])
@php ['steps' => $steps, 'next' => $next] = $journey; @endphp

<section class="journey" aria-label="Progress">
    <ol class="journey-steps">
        @foreach ($steps as $step)
            <li class="is-{{ $step['state'] }}" @if ($step['state'] === 'current') aria-current="step" @endif>
                <span class="journey-dot" aria-hidden="true">{{ $step['state'] === 'done' ? '✓' : ($step['state'] === 'skipped' ? '–' : $loop->iteration) }}</span>
                <b>{{ $step['label'] }}</b>
                <span class="journey-note">{{ $step['note'] ?? 'Not yet' }}</span>
            </li>
        @endforeach
    </ol>
    <div class="journey-next">
        <div class="bk-pay-main">
            <b>{{ $next['title'] }}</b>
            <p>{{ $next['text'] }}</p>
        </div>
        @if ($slot->isNotEmpty())
            {{ $slot }}
        @elseif ($next['label'] && $next['post'])
            <form method="POST" action="{{ $next['url'] }}">
                @csrf
                <button type="submit" class="bk-btn is-main is-big">{{ $next['label'] }}</button>
            </form>
        @elseif ($next['label'])
            <a href="{{ $next['url'] }}" class="bk-btn is-main is-big">{{ $next['label'] }}</a>
            @isset ($next['other']) <a href="{{ $next['other']['url'] }}" class="bk-btn">{{ $next['other']['label'] }}</a> @endisset
        @endif
    </div>
</section>
