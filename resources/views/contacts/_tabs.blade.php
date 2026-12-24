{{-- The three Contacts pages. `period` links keep the chosen time span where it applies. --}}
@php
    $tabs = [
        'contacts.overview' => 'Overview',
        'contacts.index' => 'All contacts',
        'contacts.referrals' => 'Referral performance',
    ];
@endphp
<nav class="ct-tabs" aria-label="Contacts pages">
    @foreach ($tabs as $route => $label)
        <a href="{{ route($route, in_array($route, ['contacts.overview', 'contacts.referrals'], true) && isset($period) && $period !== '12m' ? ['period' => $period] : []) }}"
           @if (request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
    @isset($periods)
        <span class="ct-period" role="group" aria-label="Time span">
            @foreach (App\Services\ReferralStatsService::PERIODS as $key => $label)
                <a href="{{ request()->fullUrlWithQuery(['period' => $key]) }}" @if ($period === $key) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </span>
    @endisset
</nav>
