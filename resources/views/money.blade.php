@extends('layouts.app')

@section('title', 'Money')

@section('content')
    @if (auth()->user()->isSuperAdmin())
        <x-empty-state
            title="Money"
            description="Cross-company financial summaries land here as more companies onboard." />
    @else
        @php $netPosition = $customerTotal - $supplierTotal; @endphp

        {{-- Workspace header — the net position is the single "first glance" number --}}
        <div class="relative overflow-hidden rounded-2xl mb-6" style="background: #FFFFFF; border: 1px solid #E7E2D6; box-shadow: 0 1px 2px rgba(15,23,42,.04);">
            <div class="absolute -top-20 -right-16 h-64 w-64 rounded-full opacity-[0.05] blur-3xl" style="background: radial-gradient(circle, #D98262, transparent 70%);"></div>

            <div class="relative px-6 py-6 sm:px-8">
                <p class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.2em] mb-2" style="color: #D98262;">
                    <span class="h-px w-6" style="background: #D98262;"></span>
                    Financial Position
                </p>
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 class="text-[26px] sm:text-[28px] font-semibold tracking-tight" style="color: #172342;">Money</h1>
                        <p class="mt-1.5 text-sm" style="color: #718096;">Who owes you, and who you owe, across confirmed and completed bookings.</p>
                    </div>
                    <div class="text-right">
                        <p class="text-[11px] font-medium uppercase tracking-wide" style="color: #94A3B8;">Net position</p>
                        <p class="text-[32px] leading-none font-semibold tabular-nums mt-1" style="color: {{ $netPosition >= 0 ? '#6FE0B8' : '#F0A98A' }};">
                            {{ $netPosition >= 0 ? '+' : '−' }}{{ number_format(abs($netPosition), 0) }}
                        </p>
                        <p class="text-xs mt-0.5" style="color: #94A3B8;">{{ $netPosition >= 0 ? 'More owed to you than you owe' : 'You owe more than is owed to you' }}</p>
                    </div>
                </div>

                <div class="mt-5 grid grid-cols-2 sm:grid-cols-4 gap-4 border-t pt-5" style="border-color: rgba(255,255,255,.1);">
                    <div>
                        <p class="text-[11px] font-medium uppercase tracking-wide" style="color: #94A3B8;">Owed to you</p>
                        <p class="text-lg font-semibold tabular-nums mt-0.5" style="color: #F0A98A;">{{ number_format($customerTotal, 0) }}</p>
                        <p class="text-[11px] mt-0.5" style="color: #94A3B8;">{{ $customerBalances->total() }} {{ Str::plural('customer', $customerBalances->total()) }}</p>
                    </div>
                    <div>
                        <p class="text-[11px] font-medium uppercase tracking-wide" style="color: #94A3B8;">You owe suppliers</p>
                        <p class="text-lg font-semibold tabular-nums mt-0.5" style="color: #F0A98A;">{{ number_format($supplierTotal, 0) }}</p>
                        <p class="text-[11px] mt-0.5" style="color: #94A3B8;">{{ $supplierBalances->total() }} {{ Str::plural('supplier', $supplierBalances->total()) }}</p>
                    </div>
                    <div>
                        <p class="text-[11px] font-medium uppercase tracking-wide" style="color: #94A3B8;">Collected today</p>
                        <p class="text-lg font-semibold tabular-nums mt-0.5" style="color: #172342;">{{ number_format($collectedToday, 0) }}</p>
                        <p class="text-[11px] mt-0.5" style="color: #94A3B8;">Customer payments</p>
                    </div>
                    <div>
                        <p class="text-[11px] font-medium uppercase tracking-wide" style="color: #94A3B8;">Collected this month</p>
                        <p class="text-lg font-semibold tabular-nums mt-0.5" style="color: #172342;">{{ number_format($collectedThisMonth, 0) }}</p>
                        <p class="text-[11px] mt-0.5" style="color: #94A3B8;">{{ now()->format('F Y') }}</p>
                    </div>
                </div>
            </div>
        </div>

        @include('money._due')

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            {{-- Customers who owe --}}
            <div>
                <div class="flex items-end justify-between mb-2.5">
                    <div>
                        <h3 class="text-sm font-semibold" style="color: #172342;">Customers who owe</h3>
                        <p class="text-xs mt-0.5" style="color: #718096;">Customers owe <span class="font-semibold" style="color: #D99A28;">{{ number_format($customerTotal, 0) }}</span></p>
                    </div>
                    <div class="flex items-center gap-1 text-xs">
                        <a href="{{ request()->fullUrlWithQuery(['customer_sort' => 'outstanding', 'customer_page' => null]) }}"
                           class="px-2.5 py-1.5 rounded-md font-semibold" style="{{ $customerSort === 'outstanding' ? 'background:#172342;color:#fff;' : 'color:#718096;' }}">Amount</a>
                        <a href="{{ request()->fullUrlWithQuery(['customer_sort' => 'name', 'customer_page' => null]) }}"
                           class="px-2.5 py-1.5 rounded-md font-semibold" style="{{ $customerSort === 'name' ? 'background:#172342;color:#fff;' : 'color:#718096;' }}">Name</a>
                    </div>
                </div>

                <div class="rounded-2xl bg-white overflow-hidden" style="border: 1px solid #E7E2D6; box-shadow: 0 1px 2px rgba(23,35,66,.04);">
                    @forelse ($customerBalances as $row)
                        <a href="{{ route('customers.show', $row->id) }}" class="flex items-center gap-3 px-4 py-3 transition-colors hover:bg-[#F8F7F3]" style="{{ ! $loop->first ? 'border-top: 1px solid #E7E2D6;' : '' }}">
                            <x-avatar :name="$row->name" size="sm" />
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium truncate" style="color: #172342;">{{ $row->name }}</p>
                            </div>
                            <span class="text-sm font-semibold tabular-nums" style="color: #D99A28;">{{ number_format($row->outstanding, 2) }}</span>
                        </a>
                    @empty
                        <div class="flex flex-col items-center text-center px-6 py-10">
                            <span class="flex h-12 w-12 items-center justify-center rounded-full mb-3" style="background: rgba(21,155,114,.1); color: #16A36A;">
                                <svg class="h-6 w-6" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" /></svg>
                            </span>
                            <p class="text-sm font-semibold" style="color: #172342;">All customer payments are up to date</p>
                            <p class="text-xs mt-1 max-w-[26ch]" style="color: #718096;">No active booking has an outstanding balance.</p>
                        </div>
                    @endforelse
                </div>

                @if ($customerBalances->hasPages())
                    <div class="mt-3">{{ $customerBalances->onEachSide(1)->links() }}</div>
                @endif
            </div>

            {{-- Suppliers we owe --}}
            <div>
                <div class="flex items-end justify-between mb-2.5">
                    <div>
                        <h3 class="text-sm font-semibold" style="color: #172342;">Suppliers we owe</h3>
                        <p class="text-xs mt-0.5" style="color: #718096;">Suppliers owed <span class="font-semibold" style="color: #D99A28;">{{ number_format($supplierTotal, 0) }}</span></p>
                    </div>
                    <div class="flex items-center gap-1 text-xs">
                        <a href="{{ request()->fullUrlWithQuery(['supplier_sort' => 'payable', 'supplier_page' => null]) }}"
                           class="px-2.5 py-1.5 rounded-md font-semibold" style="{{ $supplierSort === 'payable' ? 'background:#172342;color:#fff;' : 'color:#718096;' }}">Amount</a>
                        <a href="{{ request()->fullUrlWithQuery(['supplier_sort' => 'name', 'supplier_page' => null]) }}"
                           class="px-2.5 py-1.5 rounded-md font-semibold" style="{{ $supplierSort === 'name' ? 'background:#172342;color:#fff;' : 'color:#718096;' }}">Name</a>
                    </div>
                </div>

                <div class="rounded-2xl bg-white overflow-hidden" style="border: 1px solid #E7E2D6; box-shadow: 0 1px 2px rgba(23,35,66,.04);">
                    @forelse ($supplierBalances as $row)
                        <a href="{{ route('suppliers.show', $row->id) }}" class="flex items-center gap-3 px-4 py-3 transition-colors hover:bg-[#F8F7F3]" style="{{ ! $loop->first ? 'border-top: 1px solid #E7E2D6;' : '' }}">
                            <x-avatar :name="$row->name" size="sm" />
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium truncate" style="color: #172342;">{{ $row->name }}</p>
                            </div>
                            <span class="text-sm font-semibold tabular-nums" style="color: #D99A28;">{{ number_format($row->payable, 2) }}</span>
                        </a>
                    @empty
                        <div class="flex flex-col items-center text-center px-6 py-10">
                            <span class="flex h-12 w-12 items-center justify-center rounded-full mb-3" style="background: rgba(21,155,114,.1); color: #16A36A;">
                                <svg class="h-6 w-6" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" /></svg>
                            </span>
                            <p class="text-sm font-semibold" style="color: #172342;">No supplier payments currently due</p>
                            <p class="text-xs mt-1 max-w-[26ch]" style="color: #718096;">Every supplier with a cost is fully paid.</p>
                        </div>
                    @endforelse
                </div>

                @if ($supplierBalances->hasPages())
                    <div class="mt-3">{{ $supplierBalances->onEachSide(1)->links() }}</div>
                @endif
            </div>
        </div>
    @endif
@endsection
