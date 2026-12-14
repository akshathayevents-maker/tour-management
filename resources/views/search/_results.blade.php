{{-- Search answers, grouped by kind. Used under the search box ($inBox, loaded by search.js) and on the results page. --}}
@if ($groups->isEmpty())
    <p class="find-none">{{ $isEnough ? "Nothing found for “{$text}”. Try part of the name or the last digits of the phone number." : 'Type at least 2 letters, or a booking number.' }}</p>
@else
    @foreach ($groups as $kind => $group)
        @php $shown = $group['rows']->count(); @endphp
        <section class="find-group" aria-label="{{ $group['label'] }}">
            <h3>{{ $group['label'] }} <span>{{ $group['total'] > $shown ? 'Showing '.$shown.' of '.number_format($group['total']) : number_format($group['total']) }}</span></h3>
            <ul>
                @foreach ($group['rows'] as $row)
                    <li>
                        <a href="{{ $row['url'] }}" class="find-row">
                            <span class="find-text"><b>{{ $row['title'] }}</b> @if ($row['meta']) <small>{{ $row['meta'] }}</small> @endif</span>
                            @if ($row['status']) <x-status-badge :color="$row['color']" :label="$row['status']" class="shrink-0" /> @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach
    @if ($inBox && $total > $groups->sum(fn ($group) => $group['rows']->count()))
        <a href="{{ route('search', ['q' => $text]) }}" class="find-all">See all {{ number_format($total) }} results</a>
    @elseif (! $inBox && $groups->contains(fn ($group) => $group['total'] > $group['rows']->count()))
        <p class="find-none">Long lists are cut short. Type more of the name or number to narrow them.</p>
    @endif
@endif
