@props(['tone', 'icon', 'title', 'sub' => null, 'optional' => false])
@php $id = 'fm-'.Str::slug($title); @endphp

<section {{ $attributes->class(['dash-panel', $tone]) }} aria-labelledby="{{ $id }}">
    <x-dash.panel-head :id="$id" :title="$title" :sub="$sub" :icon="$icon">
        @if ($optional) <span class="fm-optional">Optional</span> @endif
    </x-dash.panel-head>
    <div class="fm-body">{{ $slot }}</div>
</section>
