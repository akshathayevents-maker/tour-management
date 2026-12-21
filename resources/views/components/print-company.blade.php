{{-- Name and contact details at the top of every printed document. --}}
@props(['company'])

<div>
    <p class="text-lg font-semibold tracking-tight text-slate-900">{{ $company->name }}</p>
    @if ($company->address) <p class="mt-0.5 max-w-xs whitespace-pre-line text-xs text-slate-500">{{ $company->address }}</p> @endif
    @if ($company->email || $company->phone)
        <p class="text-xs text-slate-500 mt-0.5">{{ collect([$company->email, $company->phone])->filter()->join(' · ') }}</p>
    @endif
</div>
