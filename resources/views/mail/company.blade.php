{{-- The framework's notification email, under the company's name instead of the app's. --}}
<x-mail::layout>
<x-slot:header>
<x-mail::header :url="config('app.url')">
{{ $brand }}
</x-mail::header>
</x-slot:header>

# {{ $greeting }}

@foreach ($introLines as $line)
{{ $line }}

@endforeach
<x-mail::button :url="$actionUrl">
{{ $actionText }}
</x-mail::button>

@foreach ($outroLines as $line)
{{ $line }}

@endforeach
Regards,<br>
{{ $brand }}

<x-slot:subcopy>
<x-mail::subcopy>
If the "{{ $actionText }}" button does not work, copy this address into your web browser: <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-mail::subcopy>
</x-slot:subcopy>

<x-slot:footer>
<x-mail::footer>
© {{ date('Y') }} {{ $brand }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
