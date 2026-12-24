{{-- Who sent this enquiry, and any commission owed to them. Commission is kept apart from every customer and supplier figure. --}}
@php
    $referrer = $enquiry->referrer;
    $commission = $enquiry->commission;
    $bag = $errors->getBag('commission');
    $methods = collect(App\Enums\PaymentMethod::cases())->mapWithKeys(fn ($m) => [$m->value => $m->label()]);
@endphp

<section class="dash-panel is-bookings" aria-labelledby="ref-title">
    <x-dash.panel-head id="ref-title" icon="people" title="How they found you">
        @can('update', $enquiry) <a href="{{ route('enquiries.edit', $enquiry) }}#fm-how-they-found-you">Change</a> @endcan
    </x-dash.panel-head>

    @if (! $referrer && ! $enquiry->source && ! $enquiry->campaign)
        <p class="dash-none">Not recorded. <a href="{{ route('enquiries.edit', $enquiry) }}#fm-how-they-found-you" class="bk-text-btn">Say who referred them</a></p>
    @else
        <dl class="ct-ref-box">
            @if ($referrer)
                <div><dt>Referred by</dt><dd>
                    <a href="{{ route('contacts.show', $referrer) }}" class="desk-title">{{ $referrer->name }}</a>
                    <span class="desk-context">{{ collect([$enquiry->referral_type?->label(), $referrer->organisation, $referrer->is_active ? null : 'inactive contact'])->filter()->join(' · ') }}</span>
                </dd></div>
            @endif
            @if ($enquiry->source) <div><dt>Source</dt><dd>{{ $enquiry->source->label() }}</dd></div> @endif
            @if ($enquiry->campaign) <div><dt>Campaign</dt><dd>{{ $enquiry->campaign }}</dd></div> @endif
            @if ($enquiry->referral_notes) <div><dt>Notes</dt><dd>{{ $enquiry->referral_notes }}</dd></div> @endif
        </dl>
    @endif

    @if ($referrer)
        <div class="ct-commission">
            @if ($bag->any()) <p class="fm-warn">{{ $bag->first() }}</p> @endif
            @if ($commission)
                <p>
                    <span class="ix-tag hue-{{ $commission->status->hue() }}">Commission {{ Str::lower($commission->status->label()) }}</span>
                    <b>{{ number_format((float) $commission->amount, 2) }}</b>
                    @if ($commission->paid_on) <span class="desk-context">on {{ $commission->paid_on->format('j M Y') }}{{ $commission->paid_method ? ' by '.App\Enums\PaymentMethod::from($commission->paid_method)->label() : '' }}</span> @endif
                </p>
                @if ($commission->note) <p class="desk-context">{{ $commission->note }}</p> @endif
            @else
                <p class="desk-context">No commission recorded.{{ $referrer->commission_terms ? ' Agreed: '.$referrer->commission_terms : '' }}</p>
            @endif

            @can('update', $enquiry)
                <details class="bk-fold" @if ($bag->any()) open @endif>
                    <summary class="bk-text-btn">{{ $commission ? 'Change commission' : '+ Record commission' }}</summary>
                    <form method="POST" action="{{ $commission ? route('referral-commissions.update', $commission) : route('referral-commissions.store', $enquiry) }}" class="bk-form">
                        @csrf
                        @if ($commission) @method('PATCH') @endif
                        <label class="bk-label">Amount
                            <input type="number" name="amount" step="0.01" min="0.01" required value="{{ old('amount', $commission?->amount) }}" class="bk-input" inputmode="decimal">
                        </label>
                        <label class="bk-label">Status
                            <select name="status" class="bk-input">
                                @foreach (App\Enums\CommissionStatus::cases() as $status)
                                    <option value="{{ $status->value }}" @selected(old('status', $commission?->status->value ?? 'owed') === $status->value)>{{ $status->label() }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="bk-label">Paid on <small>if paid</small>
                            <input type="date" name="paid_on" max="{{ now()->format('Y-m-d') }}" value="{{ old('paid_on', $commission?->paid_on?->format('Y-m-d')) }}" class="bk-input">
                        </label>
                        <label class="bk-label">Paid by
                            <select name="paid_method" class="bk-input">
                                <option value="">Not paid yet</option>
                                @foreach ($methods as $value => $label)
                                    <option value="{{ $value }}" @selected(old('paid_method', $commission?->paid_method) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="bk-label is-span">Note
                            <input type="text" name="note" maxlength="500" value="{{ old('note', $commission?->note) }}" class="bk-input" placeholder="5% of the package">
                        </label>
                        <p class="fm-note is-span">Kept apart from the trip's profit, invoices and every balance.</p>
                        <div class="bk-form-end"><button class="bk-btn is-main is-small">{{ $commission ? 'Save' : 'Record commission' }}</button></div>
                    </form>
                    @if ($commission && $commission->status !== App\Enums\CommissionStatus::Paid)
                        <form method="POST" action="{{ route('referral-commissions.destroy', $commission) }}" data-confirm="Remove this commission record?">
                            @csrf @method('DELETE')
                            <button class="bk-text-btn is-danger">Remove commission</button>
                        </form>
                    @endif
                </details>
            @endcan
        </div>
    @endif
</section>
