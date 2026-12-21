{{--
    The one thing to do now, big, with its button. The rest waits folded, so
    the page never greets anyone with a wall of tasks. Expects $next from BookingNextSteps.
--}}
@php
    $allDone = $next['requiredDone'] === $next['required'];
    $pct = $next['required'] ? (int) floor($next['requiredDone'] / $next['required'] * 100) : 100;
    $now = $allDone ? null : collect($next['open'])->first(fn ($step) => ! $step['optional'] && ! $step['waiting']) ?? ($next['open'][0] ?? null);
    $later = collect($next['open'])->reject(fn ($step) => $step === $now)->values();
@endphp
<section class="next {{ $allDone ? 'is-clear' : '' }}" aria-labelledby="next-title">
    @unless ($allDone)
        <p class="next-intro">This page is where you finish arranging {{ $booking->customer->name }}'s trip: get each hotel or cab to say yes, set the price, and note money in and out. <b>Do one step at a time. This box always shows the next one.</b></p>
    @endunless
    <div class="next-progress">
        <span class="next-count"><b>{{ $next['requiredDone'] }}</b> of {{ $next['required'] }} done</span>
        <span class="dep-bar next-bar" role="img" aria-label="{{ $pct }}% done"><span style="width: {{ $pct }}%"></span></span>
    </div>

    @if ($allDone)
        <h3 id="next-title" class="next-title">✓ Everything is arranged</h3>
        <p class="next-why">Nothing is waiting on you. After the trip, press <b>Mark completed</b> at the top.</p>
    @elseif ($now)
        <p class="next-label">Do this next</p>
        <h3 id="next-title" class="next-title">{{ $now['title'] }}</h3>
        @if ($now['why']) <p class="next-why">{{ $now['why'] }}</p> @endif
        <div class="next-acts">
            @if ($now['link'])
                <a href="{{ $now['link'][1] }}" class="bk-btn is-main is-big" data-open-target @isset($now['link'][2]) data-focus="{{ $now['link'][2] }}" @endisset>{{ $now['link'][0] }}</a>
            @endif
            @if ($now['confirm'])
                <form method="POST" action="{{ route('booking-items.status', $now['confirm']) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="confirmed">
                    <button type="submit" class="bk-btn is-big {{ $now['link'] ? '' : 'is-main' }}">They said yes: mark confirmed</button>
                </form>
            @endif
        </div>
    @endif

    @if ($later->isNotEmpty() || $next['done'])
        <details class="next-more">
            <summary>See everything left ({{ $later->count() }}) and done ({{ count($next['done']) }})</summary>
            <ol class="next-list">
                @foreach ($later as $step)
                    <li class="{{ $step['waiting'] ? 'is-waiting' : '' }}">
                        <span class="next-dot" aria-hidden="true"></span>
                        <span class="next-text">{{ $step['title'] }} @if ($step['optional']) <span class="next-tag">Optional</span> @endif</span>
                        @if ($step['link'])
                            <a href="{{ $step['link'][1] }}" class="bk-text-btn" data-open-target @isset($step['link'][2]) data-focus="{{ $step['link'][2] }}" @endisset>{{ $step['link'][0] }}</a>
                        @endif
                    </li>
                @endforeach
                @foreach ($next['done'] as $step)
                    <li class="is-done"><span class="next-dot" aria-hidden="true">✓</span><span class="next-text">{{ $step['title'] }}</span></li>
                @endforeach
            </ol>
        </details>
    @endif
</section>
