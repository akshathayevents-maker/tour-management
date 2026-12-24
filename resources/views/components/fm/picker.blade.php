{{--
    Search-as-you-type picker. Opens with a short list so the common case is
    a single tap. `initial` is ['items' => …, 'total' => …].
--}}
@props(['name', 'label', 'url', 'initial', 'selected' => null, 'placeholder', 'noun', 'listTitle', 'emptyText', 'required' => true])

<div class="fm-picker" data-fm-picker @unless ($required) data-optional @endunless data-url="{{ $url }}" data-noun="{{ $noun }}" data-list-title="{{ $listTitle }}" data-empty="{{ $emptyText }}">
    <input type="hidden" name="{{ $name }}" value="{{ $selected['id'] ?? '' }}" data-picker-value>
    <script type="application/json" data-picker-data>@json(['initial' => $initial, 'selected' => $selected])</script>

    <div class="fm-picked" data-picker-chosen @unless ($selected) hidden @endunless>
        <div class="fm-picked-text">
            <p class="fm-picked-title" data-picker-title>{{ $selected['title'] ?? '' }}</p>
            <p class="fm-picked-meta" data-picker-meta>{{ $selected['meta'] ?? '' }}</p>
        </div>
        <button type="button" class="bk-btn is-small" data-picker-change>Change</button>
    </div>
    <p class="fm-warn" data-picker-warn hidden></p>

    <div data-picker-search @if ($selected) hidden @endif>
        <label for="{{ $name }}-search" class="bk-label">{{ $label }}@if ($required)<span class="fm-req" aria-hidden="true"> *</span>@endif</label>
        <input id="{{ $name }}-search" type="text" class="bk-input" placeholder="{{ $placeholder }}" autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="search"
            role="combobox" aria-autocomplete="list" aria-expanded="true" aria-controls="{{ $name }}-options" aria-describedby="{{ $name }}-error">
        <p class="fm-sub" data-picker-status aria-live="polite"></p>
        <ul id="{{ $name }}-options" class="fm-options" role="listbox" aria-label="{{ $label }}" data-picker-list></ul>
        {{ $slot }}
    </div>
    <x-fm.error :name="$name" />
</div>
