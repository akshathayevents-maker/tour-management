{{-- One worklist for everything that needs a person to act, ordered by the
     date it bites. Counts and amounts are true totals; rows are capped per
     category. Filter pills are enhanced in app.js and harmless without it. --}}
@php
    $tags = ['answer' => 'Answer', 'collect' => 'Collect', 'pay' => 'Pay', 'confirm' => 'Confirm', 'follow' => 'Follow up', 'prepare' => 'Prepare'];
    $open = collect($actionDesk['categories'])->filter(fn ($c) => $c['count'] > 0);
    $clear = collect($actionDesk['categories'])->filter(fn ($c) => $c['count'] === 0);
@endphp

<section class="dash-panel is-action {{ $open->isEmpty() ? 'is-clear' : '' }}" aria-labelledby="desk-title" data-desk>
    <x-dash.panel-head id="desk-title" icon="action"
        :title="'Needs action'.($actionDesk['total'] > 0 ? ' ('.$actionDesk['total'].')' : '')"
        :sub="$actionDesk['total'] > 0 ? 'Earliest date first' : null">
        @if ($hasTeam)
            <nav class="desk-scope" aria-label="Whose work">
                <a href="{{ route('dashboard', ['desk' => 'everyone']) }}" @if (! $onlyMine) aria-current="true" @endif>Everyone</a>
                <a href="{{ route('dashboard', ['desk' => 'mine']) }}" @if ($onlyMine) aria-current="true" @endif>Only mine</a>
            </nav>
        @endif
    </x-dash.panel-head>

    <div>
        @if ($open->isEmpty())
            <p class="desk-clear is-only">
                <span class="desk-check" aria-hidden="true">&#10003;</span>
                {{ $onlyMine ? 'Nothing you look after needs action.' : 'Nothing needs action. Balances, suppliers, follow-ups and departures are all in order.' }}
            </p>
        @else
            @if ($open->count() > 1)
                <div class="desk-filters" role="group" aria-label="Filter by type">
                    <button type="button" class="desk-filter" data-desk-filter="" aria-pressed="true">All <b>{{ $actionDesk['total'] }}</b></button>
                    @foreach ($open as $key => $category)
                        <button type="button" class="desk-filter" data-desk-filter="{{ $key }}" aria-pressed="false">
                            {{ $category['label'] }} <b>{{ $category['count'] }}</b>
                            @if ($category['amount']) <span>{{ number_format($category['amount'], 0) }}</span> @endif
                        </button>
                    @endforeach
                </div>
            @endif

            <ul class="desk-list">
                @foreach ($actionDesk['rows'] as $row)
                    <li data-desk-row="{{ $row['key'] }}">
                        <a href="{{ $row['url'] }}" class="desk-row is-{{ $row['tone'] }}">
                            <span class="desk-tag is-{{ $row['key'] }}">{{ $tags[$row['key']] }}</span>
                            <span class="desk-main">
                                <span class="desk-title">{{ $row['title'] }}</span>
                                <span class="desk-context">{{ $row['context'] }}</span>
                            </span>
                            <span class="desk-when">
                                @if ($row['relative']) <span class="desk-relative">{{ $row['relative'] }}</span> @endif
                                <span class="desk-context">{{ $row['when'] }}</span>
                            </span>
                            <span class="desk-amount">{{ $row['amount'] !== null ? number_format($row['amount'], 0) : '' }}</span>
                            <span class="desk-go" aria-hidden="true">&rarr;</span>
                        </a>
                    </li>
                @endforeach
            </ul>

            @if ($actionDesk['total'] > $actionDesk['rows']->count())
                <div class="desk-more">
                    @foreach ($open as $key => $category)
                        @if (($hidden = $category['count'] - $category['rows']->count()) > 0)
                            <a href="{{ $category['more'][1] }}" data-desk-row="{{ $key }}">+{{ $hidden }} more {{ Str::plural($category['more'][0], $hidden) }}</a>
                        @endif
                    @endforeach
                </div>
            @endif

            @if ($clear->isNotEmpty())
                <p class="desk-clear">
                    @foreach ($clear as $category)
                        <span><span class="desk-check" aria-hidden="true">&#10003;</span> {{ $category['clear'] }}</span>
                    @endforeach
                </p>
            @endif
        @endif
    </div>
</section>
