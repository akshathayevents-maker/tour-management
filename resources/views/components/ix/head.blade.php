{{-- Compact navy page header shared by the list pages: name, one live sentence, primary action. --}}
@props(['title'])

<header class="bk-hero ix-hero">
    <div class="ix-hero-text">
        <h2>{{ $title }}</h2>
        <p>{{ $slot }}</p>
    </div>
    @isset($actions)
        <div class="ix-hero-actions">{{ $actions }}</div>
    @endisset
</header>
