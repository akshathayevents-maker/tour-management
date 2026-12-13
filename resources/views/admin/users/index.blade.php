@extends('layouts.app')

@section('title', 'Users')

@section('content')
@php
    $platform = auth()->user()->isSuperAdmin();
    $filtered = request()->anyFilled(['q', 'status']);
    $status = request('status');
    $inactiveUsers = $totalUsers - $activeUsers;
    $link = fn (?string $to) => route('admin.users.index', array_filter(['q' => request('q'), 'status' => $to]));
    $hues = ['super_admin' => 'indigo', 'company_admin' => 'purple', 'company_user' => 'blue'];
@endphp

<div class="dash bk">
    <x-ix.head title="Users">
        <strong>{{ number_format($activeUsers) }}</strong> of {{ number_format($totalUsers) }} {{ Str::plural('person', $totalUsers) }}
        {{ $platform ? 'across every company' : 'in your company' }} {{ $activeUsers === 1 ? 'has' : 'have' }} an active account.
        <x-slot:actions>
            <a href="{{ route('admin.users.create') }}" class="bk-hero-btn is-main">Add user</a>
        </x-slot:actions>
    </x-ix.head>

    <nav class="ix-stages is-three" aria-label="Filter users">
        <x-ix.stage label="Everyone" :count="$totalUsers" hue="navy" :href="$link(null)" :active="! in_array($status, ['active', 'inactive'], true)" />
        <x-ix.stage label="Active" :count="$activeUsers" hue="green" :href="$link('active')" :active="$status === 'active'" />
        <x-ix.stage label="Inactive" :count="$inactiveUsers" hue="slate" :href="$link('inactive')" :active="$status === 'inactive'" />
    </nav>

    <section class="dash-panel is-activity" aria-labelledby="user-list" style="--cols: minmax(13rem, 1fr) 9rem 6rem minmax(8rem, 24.5rem)">
        <x-dash.panel-head id="user-list" icon="people" title="{{ $filtered ? 'Matching users' : 'All users' }}"
            :sub="$users->total() > 0 ? 'Showing '.$users->firstItem().' to '.$users->lastItem().' of '.number_format($users->total()).', newest first' : null" />

        <x-ix.tools :action="route('admin.users.index')" placeholder="Name or email" :keep="['status']" />

        @if ($users->isEmpty())
            <x-ix.empty :filtered="$filtered" :clear="route('admin.users.index')" title="No users yet">
                <p>Add the first person. They get an email to choose their own password.</p>
            </x-ix.empty>
        @else
            <div class="ix-cols" aria-hidden="true"><span>Person</span><span>Role</span><span>Status</span><span></span></div>
            @foreach ($users as $user)
                @php
                    $isMe = $user->is(auth()->user());
                    $companyOff = $user->company && ! $user->company->is_active;
                    $question = $user->is_active
                        ? "Deactivate {$user->name}? They will immediately lose access."
                        : "Activate {$user->name}? They will be able to sign in again.";
                @endphp
                <article class="ix-row {{ $user->is_active ? '' : 'is-off' }}">
                    <div class="ix-who is-first">
                        <x-avatar :name="$user->name" />
                        <div>
                            <span class="desk-title" title="{{ $user->name }}">{{ $user->name }}{{ $isMe ? ' (you)' : '' }}</span>
                            <span class="desk-context" title="{{ $user->email }}">{{ $user->email }}</span>
                            @if ($platform && $user->company)
                                <span class="desk-context" title="{{ $user->company->name }}">{{ $companyOff ? 'Inactive company: ' : '' }}{{ $user->company->name }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="ix-cell" data-label="Role">
                        @forelse ($user->roles as $role)
                            <span class="ix-tag hue-{{ $hues[$role->name] ?? 'slate' }}">{{ Str::headline($role->name) }}</span>
                        @empty
                            <span class="desk-context">No role</span>
                        @endforelse
                    </div>
                    <div class="ix-cell is-corner"><span class="ix-tag {{ $user->is_active ? 'hue-green' : 'is-blank' }}">{{ $user->is_active ? 'Active' : 'Inactive' }}</span></div>
                    <div class="ix-acts is-full is-end">
                        @can('update', $user)
                            @if ($user->company_id)
                                <a href="{{ route('admin.users.hand-over', $user) }}" class="bk-btn is-small" aria-label="Hand over {{ $user->name }}'s work">Hand over work</a>
                            @endif
                            @unless ($isMe)
                                @if ($user->is_active && ! $companyOff)
                                    <form method="POST" action="{{ route('admin.users.send-link', $user) }}" onsubmit="return confirm(@js("Email {$user->name} a new link to choose a password? If they have a password already, it keeps working until they use the link."));">
                                        @csrf
                                        <button type="submit" class="bk-btn is-small">Send new link<span class="sr-only"> to {{ $user->name }}</span></button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('admin.users.toggle-active', $user) }}" onsubmit="return confirm(@js($question));">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="bk-btn is-small {{ $user->is_active ? 'is-danger' : '' }}">{{ $user->is_active ? 'Deactivate' : 'Activate' }}<span class="sr-only"> {{ $user->name }}</span></button>
                                </form>
                            @endunless
                        @endcan
                    </div>
                </article>
            @endforeach
            @if ($users->hasPages()) <div class="ix-pages">{{ $users->links() }}</div> @endif
        @endif
    </section>
</div>
@endsection
