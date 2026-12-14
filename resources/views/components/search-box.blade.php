{{-- Searches while typing (search.js). Without scripts, Enter opens the results page. --}}
@props(['id', 'value' => '', 'focus' => false])

<form method="GET" action="{{ route('search') }}" role="search" class="find" data-find data-no-busy>
    <svg class="find-icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.45 4.39l3.08 3.08a.75.75 0 11-1.06 1.06l-3.08-3.08A7 7 0 012 9z" clip-rule="evenodd" /></svg>
    <input type="search" id="{{ $id }}" name="q" value="{{ $value }}" maxlength="100" autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="search"
        placeholder="Name, phone or booking number" aria-label="Search everything" aria-controls="{{ $id }}-results" aria-expanded="false" @if ($focus) autofocus @endif>
    <kbd class="find-key" aria-hidden="true">/</kbd>
    <div class="find-box" id="{{ $id }}-results" data-find-results hidden></div>
    <p class="sr-only" role="status" data-find-status></p>
</form>
