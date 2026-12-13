@extends('layouts.app')

@section('title', 'Companies')

@section('content')
@php
    $filtered = request()->anyFilled(['q', 'status']);
    $status = request('status');
    $link = fn (?string $to) => route('admin.companies.index', array_filter(['q' => request('q'), 'status' => $to]));
@endphp

<div class="dash bk">
    <x-ix.head title="Companies">
        @if ($totalCompanies === 0)
            Every travel company that uses this platform.
        @else
            <strong>{{ number_format($activeCompanies) }}</strong> of {{ number_format($totalCompanies) }} {{ Str::plural('company', $totalCompanies) }} can use the platform.
        @endif
        <x-slot:actions>
            <a href="{{ route('admin.companies.create') }}" class="bk-hero-btn is-main">Add company</a>
        </x-slot:actions>
    </x-ix.head>

    @if ($totalCompanies > 0)
        <nav class="ix-stages is-three" aria-label="Filter companies">
            <x-ix.stage label="All" :count="$totalCompanies" hue="navy" :href="$link(null)" :active="! in_array($status, ['active', 'inactive'], true)" />
            <x-ix.stage label="Active" :count="$activeCompanies" hue="green" :href="$link('active')" :active="$status === 'active'" />
            <x-ix.stage label="Inactive" :count="$totalCompanies - $activeCompanies" hue="slate" :href="$link('inactive')" :active="$status === 'inactive'" />
        </nav>
    @endif

    <section class="dash-panel is-bookings" aria-labelledby="company-list" style="--cols: minmax(0, 1.6fr) minmax(0, 1fr) 8rem 8rem 8rem">
        <x-dash.panel-head id="company-list" icon="services" title="{{ $filtered ? 'Matching companies' : 'All companies' }}"
            :sub="$companies->total() > 0 ? 'Showing '.$companies->firstItem().' to '.$companies->lastItem().' of '.number_format($companies->total()).', newest first' : null" />

        @if ($totalCompanies > 0)
            <x-ix.tools :action="route('admin.companies.index')" placeholder="Company name or email" :keep="['status']" />
        @endif

        @if ($companies->isEmpty())
            <x-ix.empty :filtered="$filtered" :clear="route('admin.companies.index')" title="No companies yet">
                <p>Add the first company, then add a user who will run it.</p>
                <a href="{{ route('admin.companies.create') }}" class="bk-btn is-main">Add your first company</a>
            </x-ix.empty>
        @else
            <div class="ix-cols" aria-hidden="true"><span>Company</span><span>Users</span><span>Added</span><span>Status</span><span></span></div>
            @foreach ($companies as $company)
                @php
                    $people = $company->active_users_count.' '.Str::plural('user', $company->active_users_count);
                    $question = $company->is_active
                        ? "Deactivate {$company->name}? ".($company->active_users_count ? "Its {$people} will immediately lose access." : 'Nobody will be able to sign in to it.')
                        : "Activate {$company->name}? Its active users will be able to sign in again.";
                @endphp
                <article class="ix-row {{ $company->is_active ? '' : 'is-off' }}">
                    <div class="ix-cell is-first">
                        <a href="{{ route('admin.companies.edit', $company) }}" class="desk-title ix-link" title="{{ $company->name }}">{{ $company->name }}</a>
                        <span class="desk-context">{{ collect([$company->phone, $company->email])->filter()->join(' · ') ?: 'No contact details' }}</span>
                    </div>
                    <div class="ix-cell" data-label="Users">
                        @if ($company->users_count === 0)
                            <a href="{{ route('admin.users.create', ['company' => $company->id]) }}" class="bk-text-btn ix-above">Add the first user</a>
                        @else
                            <span class="desk-relative">{{ number_format($company->active_users_count) }} active</span>
                            @if ($off = $company->users_count - $company->active_users_count) <span class="desk-context">{{ number_format($off) }} inactive</span> @endif
                        @endif
                    </div>
                    <div class="ix-cell" data-label="Added"><span class="desk-relative">{{ $company->created_at?->format('j M Y') ?? 'Not known' }}</span></div>
                    <div class="ix-cell is-corner"><span class="ix-tag {{ $company->is_active ? 'hue-green' : 'is-blank' }}">{{ $company->is_active ? 'Active' : 'Inactive' }}</span></div>
                    <form method="POST" action="{{ route('admin.companies.toggle-active', $company) }}" class="ix-acts is-full is-end ix-above" onsubmit="return confirm(@js($question));">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="bk-btn is-small {{ $company->is_active ? 'is-danger' : '' }}">{{ $company->is_active ? 'Deactivate' : 'Activate' }}<span class="sr-only"> {{ $company->name }}</span></button>
                    </form>
                </article>
            @endforeach
            @if ($companies->hasPages()) <div class="ix-pages">{{ $companies->links() }}</div> @endif
        @endif
    </section>
</div>
@endsection
