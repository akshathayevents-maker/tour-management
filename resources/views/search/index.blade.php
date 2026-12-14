@extends('layouts.app')

@section('title', 'Search')

@section('content')
<div class="dash bk">
    <x-ix.head title="Search">
        @if ($text === '') Find customers, bookings, trips, enquiries, leads and suppliers.
        @elseif ($total > 0) <strong>{{ number_format($total) }}</strong> results for “{{ $text }}”
        @else No results for “{{ $text }}”
        @endif
    </x-ix.head>

    {{-- Phones have no search box in the top bar, only a button that leads here. --}}
    <div class="lg:hidden find-page-box"><x-search-box id="page-search" :value="$text" :focus="$text === ''" /></div>

    @if ($text !== '')
        <div class="dash-panel find-page">@include('search._results')</div>
    @endif
</div>
@endsection
