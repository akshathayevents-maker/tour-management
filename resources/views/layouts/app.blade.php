{{-- Every company sees its own name; the platform's super admin has no company. --}}
@php $brand = auth()->user()->company->name ?? 'Super Admin'; @endphp
<!DOCTYPE html>
<html lang="en" class="h-full bg-canvas">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Dashboard') · {{ $brand }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script nonce="{{ Vite::cspNonce() }}">
        // Read theme + sidebar-collapse preference before first paint, so
        // there's no flash of the wrong theme or a sidebar that visibly
        // snaps to its collapsed width after load.
        (function () {
            var theme = localStorage.getItem('meridian-theme') || 'light';
            document.documentElement.setAttribute('data-theme', theme);
            if (localStorage.getItem('meridian-sidebar-collapsed') === 'true') {
                document.documentElement.setAttribute('data-sidebar-collapsed', 'true');
            }
        })();
    </script>
</head>
<body class="h-full">
    <div class="min-h-full lg:flex">
        {{-- Mobile backdrop + slide-out drawer --}}
        <div class="app-mobile-backdrop lg:hidden" data-mobile-nav-backdrop></div>
        <aside class="app-mobile-drawer lg:hidden flex flex-col" data-mobile-nav-drawer>
            <div class="app-brand">
                <span class="app-brand-mark">{{ Str::upper(Str::substr($brand, 0, 1)) }}</span>
                <span class="app-brand-word truncate" title="{{ $brand }}">{{ $brand }}</span>
            </div>
            <nav class="flex-1 overflow-y-auto px-0 py-4" data-mobile-nav-links>
                @include('layouts.partials.nav-links')
            </nav>
            <div class="app-sidebar-footer">
                <x-avatar :name="auth()->user()->name" class="ring-2 ring-white/10" />
                <div class="app-sidebar-footer-text">
                    <p class="app-sidebar-footer-name">{{ auth()->user()->name }}</p>
                    <p class="app-sidebar-footer-company">{{ $brand }}</p>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="app-sidebar-toggle" aria-label="Log out">
                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M3 4.25A2.25 2.25 0 015.25 2h5.5A2.25 2.25 0 0113 4.25v2a.75.75 0 01-1.5 0v-2a.75.75 0 00-.75-.75h-5.5a.75.75 0 00-.75.75v11.5c0 .414.336.75.75.75h5.5a.75.75 0 00.75-.75v-2a.75.75 0 011.5 0v2A2.25 2.25 0 0110.75 18h-5.5A2.25 2.25 0 013 15.75V4.25z" clip-rule="evenodd" /><path fill-rule="evenodd" d="M6 10a.75.75 0 01.75-.75h9.546l-1.048-.943a.75.75 0 111.004-1.114l2.5 2.25a.75.75 0 010 1.114l-2.5 2.25a.75.75 0 11-1.004-1.114l1.048-.943H6.75A.75.75 0 016 10z" clip-rule="evenodd" /></svg>
                    </button>
                </form>
            </div>
        </aside>

        {{-- Mobile top bar --}}
        <div class="lg:hidden app-topbar flex items-center justify-between h-14 px-4 sticky top-0 z-30">
            <button type="button" class="app-sidebar-toggle" style="color: var(--shell-text-2);" aria-label="Open navigation" data-mobile-nav-open>
                <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm0 5a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm0 5a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1z" clip-rule="evenodd" /></svg>
            </button>
            <span class="min-w-0 truncate px-2 text-[15px] font-semibold" style="color: var(--shell-text);">{{ $brand }}</span>
            <div class="flex items-center">
                @hasanyrole('company_admin|company_user')
                    <a href="{{ route('search') }}" class="app-theme-toggle" aria-label="Search">
                        <svg class="h-[18px] w-[18px]" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.45 4.39l3.08 3.08a.75.75 0 11-1.06 1.06l-3.08-3.08A7 7 0 012 9z" clip-rule="evenodd" /></svg>
                    </a>
                @endhasanyrole
            <button type="button" class="app-theme-toggle" aria-label="Toggle theme" data-theme-toggle>
                <svg class="h-[18px] w-[18px] theme-icon-light" viewBox="0 0 20 20" fill="currentColor"><path d="M10 2a.75.75 0 01.75.75v1.5a.75.75 0 01-1.5 0v-1.5A.75.75 0 0110 2zM10 15a.75.75 0 01.75.75v1.5a.75.75 0 01-1.5 0v-1.5A.75.75 0 0110 15zM10 7a3 3 0 100 6 3 3 0 000-6zM15.657 5.404a.75.75 0 10-1.06-1.06l-1.061 1.06a.75.75 0 001.06 1.06l1.06-1.06zM6.464 14.596a.75.75 0 10-1.06-1.06l-1.06 1.06a.75.75 0 101.06 1.06l1.06-1.06zM18 10a.75.75 0 01-.75.75h-1.5a.75.75 0 010-1.5h1.5A.75.75 0 0118 10zM5 10a.75.75 0 01-.75.75h-1.5a.75.75 0 010-1.5h1.5A.75.75 0 015 10zM15.657 14.596l-1.06-1.06a.75.75 0 10-1.061 1.06l1.06 1.06a.75.75 0 001.06-1.06zM6.464 5.404L5.404 4.343a.75.75 0 10-1.06 1.06l1.06 1.061a.75.75 0 001.06-1.06z" /></svg>
                <svg class="h-[18px] w-[18px] theme-icon-dark" style="display: none;" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M7.455 2.004a.75.75 0 01.26.77 7 7 0 009.958 7.967.75.75 0 011.067.853A8.5 8.5 0 116.647 1.921a.75.75 0 01.808.083z" clip-rule="evenodd" /></svg>
            </button>
            </div>
        </div>

        {{-- Desktop sidebar --}}
        <aside class="hidden lg:flex lg:flex-col lg:flex-shrink-0 app-sidebar">
            <div class="app-brand">
                <span class="app-brand-mark">{{ Str::upper(Str::substr($brand, 0, 1)) }}</span>
                <span class="app-brand-word truncate" title="{{ $brand }}">{{ $brand }}</span>
            </div>

            <nav class="flex-1 overflow-y-auto py-4">
                @include('layouts.partials.nav-links')
            </nav>

            <div class="px-3 pb-2">
                <button type="button" class="app-sidebar-toggle" data-sidebar-collapse-toggle aria-label="Collapse sidebar">
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M12.79 5.23a.75.75 0 01-.02 1.06L8.832 10l3.938 3.71a.75.75 0 11-1.04 1.08l-4.5-4.25a.75.75 0 010-1.08l4.5-4.25a.75.75 0 011.06.02z" clip-rule="evenodd" /></svg>
                </button>
            </div>

            <div class="app-sidebar-footer">
                <details class="relative w-full">
                    <summary class="list-none cursor-pointer flex items-center gap-2.5 focus-visible:outline-none">
                        <x-avatar :name="auth()->user()->name" class="ring-2 ring-white/10" />
                        <div class="app-sidebar-footer-text">
                            <p class="app-sidebar-footer-name">{{ auth()->user()->name }}</p>
                            <p class="app-sidebar-footer-company">{{ $brand }}</p>
                        </div>
                        <svg class="h-4 w-4 shrink-0 app-nav-label" style="color: #6E7A9E;" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" /></svg>
                    </summary>
                    <div class="absolute left-0 bottom-full mb-2 w-full bg-white rounded-lg shadow-lg border border-slate-200 py-1.5 text-sm z-20">
                        <a href="{{ route('account.edit') }}" class="block px-3.5 py-2 text-slate-600 hover:bg-slate-50">My account</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="block w-full text-left px-3.5 py-2 text-slate-600 hover:bg-slate-50">Log out</button>
                        </form>
                    </div>
                </details>
            </div>
        </aside>

        <div class="flex-1 min-w-0 flex flex-col">
            {{-- Desktop header --}}
            <header class="hidden lg:flex app-topbar h-14 items-center gap-3 px-4 sm:px-6 shrink-0 sticky top-0 z-20">
                <h1 class="text-[15px] font-semibold app-topbar-title shrink-0">@yield('title', 'Dashboard')</h1>

                <div class="flex-1 flex justify-center min-w-0">
                    @hasanyrole('company_admin|company_user')
                        <x-search-box id="top-search" :value="request()->routeIs('search') && is_string(request('q')) ? request('q') : ''" />
                    @endhasanyrole
                </div>

                <div class="flex items-center gap-2 sm:gap-3">
                    <button type="button" class="app-theme-toggle" aria-label="Toggle theme" data-theme-toggle>
                        <svg class="h-[18px] w-[18px] theme-icon-light" viewBox="0 0 20 20" fill="currentColor"><path d="M10 2a.75.75 0 01.75.75v1.5a.75.75 0 01-1.5 0v-1.5A.75.75 0 0110 2zM10 15a.75.75 0 01.75.75v1.5a.75.75 0 01-1.5 0v-1.5A.75.75 0 0110 15zM10 7a3 3 0 100 6 3 3 0 000-6zM15.657 5.404a.75.75 0 10-1.06-1.06l-1.061 1.06a.75.75 0 001.06 1.06l1.06-1.06zM6.464 14.596a.75.75 0 10-1.06-1.06l-1.06 1.06a.75.75 0 101.06 1.06l1.06-1.06zM18 10a.75.75 0 01-.75.75h-1.5a.75.75 0 010-1.5h1.5A.75.75 0 0118 10zM5 10a.75.75 0 01-.75.75h-1.5a.75.75 0 010-1.5h1.5A.75.75 0 015 10zM15.657 14.596l-1.06-1.06a.75.75 0 10-1.061 1.06l1.06 1.06a.75.75 0 001.06-1.06zM6.464 5.404L5.404 4.343a.75.75 0 10-1.06 1.06l1.06 1.061a.75.75 0 001.06-1.06z" /></svg>
                        <svg class="h-[18px] w-[18px] theme-icon-dark" style="display: none;" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M7.455 2.004a.75.75 0 01.26.77 7 7 0 009.958 7.967.75.75 0 011.067.853A8.5 8.5 0 116.647 1.921a.75.75 0 01.808.083z" clip-rule="evenodd" /></svg>
                    </button>

                    @hasanyrole('company_admin|company_user')
                        <details class="relative">
                            <summary class="list-none flex cursor-pointer items-center gap-1.5 rounded-md bg-accent-500 text-white text-[13px] font-medium px-3 py-1.5 hover:bg-accent-600 shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500 focus-visible:ring-offset-1">
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path d="M10 3a1 1 0 011 1v5h5a1 1 0 110 2h-5v5a1 1 0 11-2 0v-5H4a1 1 0 110-2h5V4a1 1 0 011-1z" /></svg>
                                <span>Quick add</span>
                            </summary>
                            <div class="absolute right-0 mt-2 w-48 bg-white rounded-lg shadow-lg border border-slate-200 py-1.5 text-sm z-20">
                                <a href="{{ route('leads.create') }}" class="block px-3.5 py-2 hover:bg-slate-50">Lead</a>
                                <a href="{{ route('customers.create') }}" class="block px-3.5 py-2 hover:bg-slate-50">Customer</a>
                                <a href="{{ route('enquiries.create') }}" class="block px-3.5 py-2 hover:bg-slate-50">Enquiry</a>
                                <a href="{{ route('trips.create') }}" class="block px-3.5 py-2 hover:bg-slate-50">Trip</a>
                                <a href="{{ route('suppliers.create') }}" class="block px-3.5 py-2 hover:bg-slate-50">Supplier</a>
                                <a href="{{ route('follow-ups.index') }}" class="block px-3.5 py-2 hover:bg-slate-50">Follow-up</a>
                            </div>
                        </details>
                    @endhasanyrole

                    <details class="relative">
                        <summary aria-label="Account menu" class="list-none flex cursor-pointer items-center gap-2 rounded-md px-1.5 py-1 hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent-500">
                            <x-avatar :name="auth()->user()->name" size="sm" />
                        </summary>
                        <div class="absolute right-0 mt-2 w-44 bg-white rounded-lg shadow-lg border border-slate-200 py-1.5 text-sm z-20">
                            <div class="px-3.5 py-2 border-b border-slate-100">
                                <p class="text-sm font-medium text-slate-700 truncate">{{ auth()->user()->name }}</p>
                                <p class="text-xs text-slate-400 truncate">{{ $brand }}</p>
                            </div>
                            <a href="{{ route('account.edit') }}" class="block px-3.5 py-2 text-slate-600 hover:bg-slate-50">My account</a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="block w-full text-left px-3.5 py-2 text-slate-600 hover:bg-slate-50">Log out</button>
                            </form>
                        </div>
                    </details>
                </div>
            </header>

            <main class="flex-1 p-4 sm:p-6">
                @if (session('status'))
                    <x-alert type="success">{{ session('status') }}</x-alert>
                @endif

                @if (session('warning'))
                    <x-alert type="warning">{{ session('warning') }}</x-alert>
                @endif

                @if ($errors->any())
                    <x-alert type="error">
                        <ul class="list-disc list-inside space-y-0.5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </x-alert>
                @endif

                @yield('content')
            </main>
        </div>
    </div>
</body>
</html>
