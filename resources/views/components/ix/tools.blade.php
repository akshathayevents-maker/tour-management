{{-- Search and filter bar that sits inside a list panel. `keep` names the
     query filters that live elsewhere on the page and must survive a search. --}}
@props(['action', 'placeholder', 'searchLabel' => 'Search', 'keep' => [], 'filters' => []])

<form method="GET" action="{{ $action }}" class="ix-tools" role="search">
    @foreach ($keep as $name)
        @if (request()->filled($name)) <input type="hidden" name="{{ $name }}" value="{{ request($name) }}"> @endif
    @endforeach
    <label class="bk-label ix-search">{{ $searchLabel }}
        <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ $placeholder }}" class="bk-input">
    </label>
    {{ $slot }}
    <div class="ix-tools-end">
        <button type="submit" class="bk-btn is-main">Search</button>
        @if (request()->anyFilled(['q', ...$keep, ...$filters]))
            <a href="{{ $action }}" class="bk-btn">Clear all</a>
        @endif
    </div>
</form>
