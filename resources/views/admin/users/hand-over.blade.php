@extends('layouts.app')

@section('title', 'Hand over work')

@section('content')
<div class="dash bk">
    <x-ix.head title="Hand over {{ $user->name }}'s work">
        For someone who is leaving or away. Finished records keep their name.
        <x-slot:actions><a href="{{ route('admin.users.index') }}" class="bk-hero-btn">All users</a></x-slot:actions>
    </x-ix.head>

    <section class="dash-panel is-opportunities handover" aria-labelledby="handover-title">
        <x-dash.panel-head id="handover-title" icon="people" title="Work in progress" />
        @if (! $work)
            <p class="dash-none">{{ $user->name }} has no open work.</p>
        @else
            <ul class="handover-list">
                @foreach ($work as $type => $count)
                    <li><b>{{ number_format($count) }}</b> {{ $type === 'customer' ? '' : 'open ' }}{{ Str::plural($type, $count) }}</li>
                @endforeach
            </ul>
            @if ($staff->isEmpty())
                <p class="dash-none">Nobody else in this company can sign in. Add or activate a user first.</p>
            @else
                <form method="POST" action="{{ route('admin.users.hand-over.store', $user) }}" class="handover-form">
                    @csrf
                    <label class="bk-label">Who takes over?
                        <select name="to" required class="bk-input">
                            <option value="">Choose a person</option>
                            @foreach ($staff as $person)
                                <option value="{{ $person->id }}" @selected(old('to') === (string) $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="bk-btn is-main">Hand over everything</button>
                </form>
                <p class="fm-note handover-note">Planned follow-ups move with these records. To split work between people, use Hand over on each record instead.</p>
            @endif
        @endif
    </section>
</div>
@endsection
