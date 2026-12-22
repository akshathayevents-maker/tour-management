@extends('layouts.app')

@section('title', 'Money')

@section('content')
<div class="dash bk">
    @if (auth()->user()->isSuperAdmin())
        <x-ix.head title="Money">Each company sees its own money here.</x-ix.head>
        <section class="dash-panel is-neutral">
            <x-ix.empty title="Nothing to show for your account" :clear="route('money')"><p>Sign in as a company user to see who owes them and whom they owe.</p></x-ix.empty>
        </section>
    @else
        @php $difference = $customerTotal - $supplierTotal; @endphp

        <x-ix.head title="Money">
            @if ($customerTotal > 0)
                <strong>{{ number_format($customerTotal, 0) }}</strong> to collect from {{ number_format($customerBalances->total()) }} {{ Str::plural('customer', $customerBalances->total()) }}@if ($supplierTotal > 0), <strong>{{ number_format($supplierTotal, 0) }}</strong> to pay to {{ number_format($supplierBalances->total()) }} {{ Str::plural('supplier', $supplierBalances->total()) }}@endif.
            @elseif ($supplierTotal > 0)
                Customers have paid everything. <strong>{{ number_format($supplierTotal, 0) }}</strong> to pay to {{ number_format($supplierBalances->total()) }} {{ Str::plural('supplier', $supplierBalances->total()) }}.
            @else
                Nothing to collect and nothing to pay.
            @endif
            <x-slot:actions>
                <a href="{{ route('gst-register.index') }}" class="bk-hero-btn">Sales register (GST)</a>
            </x-slot:actions>
        </x-ix.head>

        <dl class="cust-stats">
            <div class="{{ $customerTotal > 0 ? 'hue-amber' : 'hue-slate' }}">
                <dt>Customers owe you</dt>
                <dd>{{ number_format($customerTotal, 0) }}</dd>
                <dd class="cust-sub">On confirmed and completed bookings</dd>
            </div>
            <div class="{{ $supplierTotal > 0 ? 'hue-red' : 'hue-slate' }}">
                <dt>You owe suppliers</dt>
                <dd>{{ number_format($supplierTotal, 0) }}</dd>
                <dd class="cust-sub">For services with a cost</dd>
            </div>
            <div class="{{ $difference < 0 ? 'hue-red' : 'hue-blue' }}">
                <dt>Difference</dt>
                <dd>{{ $difference > 0 ? '+' : ($difference < 0 ? '−' : '') }}{{ number_format(abs($difference), 0) }}</dd>
                <dd class="cust-sub">{{ $difference > 0 ? 'More owed to you than you owe' : ($difference < 0 ? 'You owe more than is owed to you' : 'Both sides are even') }}</dd>
            </div>
            <div class="hue-green">
                <dt>Received in {{ now()->format('F') }}</dt>
                <dd>{{ number_format($collectedThisMonth, 0) }}</dd>
                <dd class="cust-sub">{{ $collectedToday > 0 ? number_format($collectedToday, 0).' of it today' : 'Nothing today' }}</dd>
            </div>
        </dl>

        @include('money._due')

        <div class="bk-grid is-even">
            @include('money._balances', [
                'id' => 'customers', 'title' => 'Customers who owe you', 'icon' => 'payments', 'tone' => 'is-opportunities',
                'rows' => $customerBalances, 'amount' => 'outstanding', 'uses' => 'booking', 'route' => 'customers.show', 'model' => \App\Models\Customer::class,
                'sort' => $customerSort, 'key' => 'customer', 'none' => 'All customer payments are up to date.',
            ])
            @include('money._balances', [
                'id' => 'suppliers', 'title' => 'Suppliers you owe', 'icon' => 'suppliers', 'tone' => 'is-action',
                'rows' => $supplierBalances, 'amount' => 'payable', 'uses' => 'service', 'route' => 'suppliers.show', 'model' => \App\Models\Supplier::class,
                'sort' => $supplierSort, 'key' => 'supplier', 'none' => 'Every supplier with a cost is fully paid.',
                'foot' => $withoutSupplier > 0 ? number_format($withoutSupplier, 0).' more is for services that have no supplier chosen yet. It is not in the totals on this page.' : null,
            ])
        </div>
    @endif
</div>
@endsection
