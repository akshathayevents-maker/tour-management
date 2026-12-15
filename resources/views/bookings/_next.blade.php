{{-- What is left to arrange, with a button to the exact place for each. Expects $next from BookingNextSteps. --}}
@php
    $allDone = $next['requiredDone'] === $next['required'];
    $pct = $next['required'] ? (int) floor($next['requiredDone'] / $next['required'] * 100) : 100;
@endphp
<section class="dash-panel next" aria-labelledby="next-title">
    <div class="next-head">
        <div>
            <h3 id="next-title">{{ $allDone ? 'Everything is arranged' : 'What to do next' }}</h3>
            <p>{{ $allDone ? 'Nothing is waiting on you. After the trip, press Mark completed.' : "{$next['requiredDone']} of {$next['required']} done. Do them from the top; each button opens the place to fill in." }}</p>
        </div>
        <span class="dep-bar next-bar" role="img" aria-label="{{ $pct }}% done"><span style="width: {{ $pct }}%"></span></span>
    </div>

    @if ($next['open'])
        <ol class="next-list">
            @foreach ($next['open'] as $step)
                <li class="next-step {{ $loop->first && ! $step['optional'] ? 'is-now' : '' }} {{ $step['waiting'] ? 'is-waiting' : '' }}">
                    <span class="next-dot" aria-hidden="true"></span>
                    <div class="next-text">
                        <b>{{ $step['title'] }}</b>
                        @if ($step['optional']) <span class="next-tag">Optional</span> @endif
                        @if ($step['why']) <span>{{ $step['why'] }}</span> @endif
                    </div>
                    <div class="next-acts">
                        @if ($step['link'])
                            <a href="{{ $step['link'][1] }}" class="bk-btn is-small {{ $loop->first && ! $step['optional'] && ! $step['confirm'] ? 'is-main' : '' }}" data-open-target @isset($step['link'][2]) data-focus="{{ $step['link'][2] }}" @endisset>{{ $step['link'][0] }}</a>
                        @endif
                        @if ($step['confirm'])
                            <form method="POST" action="{{ route('booking-items.status', $step['confirm']) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="confirmed">
                                <button type="submit" class="bk-btn is-small {{ $loop->first ? 'is-main' : '' }}">Mark confirmed</button>
                            </form>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    @endif

    @if ($next['done'])
        <details class="next-done" @if (! $next['open']) open @endif>
            <summary>Done ({{ count($next['done']) }})</summary>
            <ul>
                @foreach ($next['done'] as $step)
                    <li>✓ {{ $step['title'] }}</li>
                @endforeach
            </ul>
        </details>
    @endif
</section>
