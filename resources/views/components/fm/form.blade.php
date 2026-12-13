{{--
    Shared frame for the new and edit pages: header, coloured panels in
    <x-fm.cols>, and a save bar that stays at the bottom of the screen.
    On wider screens the bar also repeats what has been filled in. `summary` maps field names to short labels.
--}}
@props(['title', 'action', 'back', 'backLabel', 'submit', 'another' => null, 'method' => null, 'summary' => [], 'saving' => 'Saving…'])

<div class="dash bk fm">
    <x-ix.head :title="$title">
        {{ $intro }}
        <x-slot:actions><a href="{{ $back }}" class="bk-hero-btn">{{ $backLabel }}</a></x-slot:actions>
    </x-ix.head>

    <form method="POST" action="{{ $action }}" class="fm-layout" data-fm @if ($errors->any()) data-fm-failed @endif>
        @csrf
        @if ($method) @method($method) @endif
        <div class="fm-main">{{ $slot }}</div>

        <div class="fm-bar">
            <dl class="fm-sum">
                @foreach ($summary as $field => $label)
                    <div><dt>{{ $label }}</dt><dd data-fm-echo="{{ $field }}" class="is-blank">Not set</dd></div>
                @endforeach
            </dl>
            <div class="fm-save">
                <button type="submit" class="bk-btn is-main" data-busy-text="{{ $saving }}">{{ $submit }}</button>
                @if ($another)
                    <button type="submit" class="bk-btn" formaction="{{ $another }}" data-busy-text="{{ $saving }}">Save and add another</button>
                @endif
                <p class="fm-keys"><kbd>Ctrl</kbd> + <kbd>Enter</kbd></p>
            </div>
        </div>
    </form>
</div>
