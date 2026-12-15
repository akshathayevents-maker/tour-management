{{-- Last lines of every page a customer opens from a link. --}}
@props(['company'])

<p>Questions? Contact {{ $company->name }}@if ($company->phone || $company->email): {{ collect([$company->phone, $company->email])->filter()->join(' or ') }}@endif.</p>
@if ($company->address) <p class="qp-address">{{ $company->address }}</p> @endif
