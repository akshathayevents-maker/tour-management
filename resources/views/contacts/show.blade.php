@extends('layouts.app')

@section('title', $contact->name)

@section('content')
@php
    $money = fn (float $value) => number_format($value, 0);
    $chat = $contact->chatNumber();
    $hello = App\Support\WhatsApp::link($chat, "Hello {$contact->name},");
    $tel = $contact->phone ? preg_replace('/[^\d+]/', '', $contact->phone) : null;
    $tomorrow = now()->addDay()->setTime(10, 0);
    $kinds = collect(App\Enums\InteractionKind::cases())->mapWithKeys(fn ($k) => [$k->value => $k->label()]);
@endphp

<div class="dash bk ct">
    <header class="bk-hero">
        <div class="bk-hero-main">
            <x-avatar :name="$contact->name" size="lg" />
            <div class="bk-hero-title">
                <div class="bk-badges">
                    <span class="dep-countdown">{{ $contact->category->label() }}</span>
                    @unless ($contact->is_active) <span class="dep-countdown is-near">Inactive</span> @endunless
                    @if (($figures->won ?? 0) > 0) <span class="dep-countdown is-live">Sends business</span> @endif
                </div>
                <h2>{{ $contact->name }}</h2>
                <p>
                    @if ($contact->organisation) {{ $contact->organisation }} @endif
                    @if ($contact->organisation && $contact->city) &middot; @endif
                    @if ($contact->city) {{ $contact->city }} @endif
                </p>
                <p class="bk-hero-meta">
                    @if ($contact->phone) <a href="tel:{{ $tel }}">{{ $contact->phone }}</a> @endif
                    @if ($contact->whatsapp && $contact->whatsapp !== $contact->phone) &middot; WhatsApp {{ $contact->whatsapp }} @endif
                    @if ($contact->email) &middot; <a href="mailto:{{ $contact->email }}">{{ $contact->email }}</a> @endif
                    @if (! $contact->phone && ! $contact->email) No phone or email yet @endif
                </p>
            </div>
        </div>
        <div class="bk-actions">
            @can('update', $contact)
                <a href="#log" class="bk-hero-btn is-main">Log a conversation</a>
            @endcan
            @if ($hello && $contact->is_active) <a href="{{ $hello }}" target="_blank" rel="noopener" class="bk-hero-btn">WhatsApp</a> @endif
            @if ($tel) <a href="tel:{{ $tel }}" class="bk-hero-btn">Call</a> @endif
            @if ($contact->is_active)
                <a href="{{ route('enquiries.create', ['referrer' => App\Services\ReferrerService::choiceFor($contact)]) }}" class="bk-hero-btn">New enquiry they referred</a>
            @endif
            @can('update', $contact) <a href="{{ route('contacts.edit', $contact) }}" class="bk-hero-btn">Edit</a> @endcan
        </div>
        @if ($contact->notes) <p class="cust-note"><b>Note</b> {{ $contact->notes }}</p> @endif
    </header>

    <x-owner-bar :record="$contact" type="contact" />

    {{-- ============ The one next step ============ --}}
    <div id="next">
    @if (! $contact->is_active)
        <p class="ct-next is-off">Inactive: they cannot be picked for new referrals. Their {{ $referralTotal }} past {{ Str::plural('referral', $referralTotal) }} still count in every figure.</p>
    @elseif ($next === null)
        <p class="ct-next is-ok">All caught up. Last spoke {{ $contact->last_contacted_at?->diffForHumans() ?? 'never' }}, nothing due.</p>
    @else
        <div @class(['ct-next', 'is-late' => ($next['late'] ?? false), 'is-thanks' => $next['kind'] === 'thank'])>
            <div class="ct-next-text">
                @switch($next['kind'])
                    @case('follow_up')
                        <b>{{ $next['late'] ? 'Late: ' : 'Today: ' }}{{ $next['followUp']->reason ?: 'Follow up' }}</b>
                        <span>Due {{ $next['followUp']->due_at->format('j M, g:i A') }}{{ $next['followUp']->notes ? ' · '.$next['followUp']->notes : '' }}</span>
                        @break
                    @case('thank')
                        <b>Say thank you</b>
                        <span>{{ $next['booking']->customer?->name }} booked {{ Str::ucfirst($next['booking']->referred_destination) }} on {{ ($next['booking']->confirmed_at ?? $next['booking']->created_at)->format('j M') }}. Nobody has told {{ $contact->name }} yet.</span>
                        @break
                    @case('planned')
                        <b>Next: {{ $next['followUp']->reason ?: 'Follow up' }}</b>
                        <span>Planned for {{ $next['followUp']->due_at->format('D j M, g:i A') }}</span>
                        @break
                    @default
                        <b>Time to reconnect</b>
                        <span>{{ $contact->last_contacted_at ? 'Nobody has spoken to them since '.$contact->last_contacted_at->format('j M Y').'.' : 'No conversation logged yet.' }}
                            @if (($figures->referred ?? 0) > 0) They have sent you {{ $figures->referred }} {{ Str::plural('enquiry', $figures->referred) }}. @endif</span>
                @endswitch
            </div>
            @can('update', $contact)
                <div class="ct-next-acts">
                    @if (in_array($next['kind'], ['follow_up', 'planned'], true))
                        <form method="POST" action="{{ route('follow-ups.complete', $next['followUp']) }}">
                            @csrf @method('PATCH')
                            <button class="bk-btn is-small is-done">Mark done</button>
                        </form>
                    @elseif ($next['kind'] === 'thank')
                        @php $thanks = App\Support\WhatsApp::link($chat, "Hello {$contact->name}, thank you for sending ".($next['booking']->customer?->name ?? 'your friend')." our way. Their trip to ".Str::ucfirst($next['booking']->referred_destination)." is booked. We are grateful."); @endphp
                        @if ($thanks) <a href="{{ $thanks }}" target="_blank" rel="noopener" class="bk-btn is-small is-main">Thank on WhatsApp</a> @endif
                        <form method="POST" action="{{ route('contact-interactions.store', $contact) }}">
                            @csrf
                            <input type="hidden" name="kind" value="whatsapp">
                            <input type="hidden" name="summary" value="Thanked them for referring {{ $next['booking']->customer?->name }} ({{ Str::ucfirst($next['booking']->referred_destination) }}).">
                            <button class="bk-btn is-small">Mark as thanked</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('follow-ups.store') }}">
                            @csrf
                            <input type="hidden" name="subject_type" value="contact">
                            <input type="hidden" name="subject_id" value="{{ $contact->id }}">
                            <input type="hidden" name="due_at" value="{{ $tomorrow->format('Y-m-d\TH:i') }}">
                            <input type="hidden" name="reason" value="Reconnect with {{ $contact->name }}">
                            <button class="bk-btn is-small is-main">Plan a call tomorrow</button>
                        </form>
                        <a href="#log" class="bk-btn is-small">Log that we spoke</a>
                    @endif
                </div>
            @endcan
        </div>
    @endif
    </div>

    {{-- ============ What they have sent ============ --}}
    <dl class="ct-metrics is-five">
        <div>
            <dt>Enquiries sent</dt>
            <dd>{{ $figures->referred ?? 0 }}</dd>
            <dd class="ct-def">{{ $recent ? $recent->referred.' in the last 12 months' : 'None in the last 12 months' }}</dd>
        </div>
        <div>
            <dt>Booked</dt>
            <dd>{{ $figures->won ?? 0 }}</dd>
            <dd class="ct-def">{{ $figures ? ($figures->rate !== null ? $figures->rate.'% of decided · ' : '').$figures->open.' open' : 'Nothing yet' }}</dd>
        </div>
        <div>
            <dt>Booked value</dt>
            <dd>{{ $money($figures->booked_value ?? 0) }}</dd>
            <dd class="ct-def">Before tax, cancelled left out</dd>
        </div>
        <div>
            <dt>Cash collected</dt>
            <dd>{{ $money($figures->collected ?? 0) }}</dd>
            <dd class="ct-def">From those customers, less refunds</dd>
        </div>
        <div>
            <dt>Last referral</dt>
            <dd class="is-text">{{ $figures?->last_referral?->format('j M Y') ?? 'None yet' }}</dd>
            <dd class="ct-def">{{ $figures?->last_referral ? $figures->last_referral->diffForHumans() : 'Credit them on the enquiry form' }}</dd>
        </div>
    </dl>

    <div class="bk-grid">
        <div class="bk-col">
            {{-- ============ Conversations and history ============ --}}
            <section class="dash-panel is-activity" id="timeline" aria-labelledby="ct-time-title">
                <x-dash.panel-head id="ct-time-title" icon="activity" title="Conversations and history"
                    :sub="$timeline['total'] > $timeline['rows']->count() ? 'Newest '.$timeline['rows']->count().' of '.$timeline['total'] : null" />

                @can('update', $contact)
                    <form method="POST" action="{{ route('contact-interactions.store', $contact) }}" class="ct-log" id="log">
                        @csrf
                        <fieldset>
                            <legend class="sr-only">What happened</legend>
                            <div class="fm-chips">
                                @foreach ($kinds as $value => $label)
                                    <label class="fm-chip"><input type="radio" name="kind" value="{{ $value }}" required @checked(old('kind', 'call') === $value)>{{ $label }}</label>
                                @endforeach
                            </div>
                        </fieldset>
                        <label class="bk-label">What was said
                            <textarea name="summary" rows="2" maxlength="2000" required class="bk-input" placeholder="Called about the Goa group. They will send two families in March.">{{ old('summary') }}</textarea>
                            @error('summary') <span class="fm-error">{{ $message }}</span> @enderror
                        </label>
                        <div class="ct-log-row">
                            <label class="bk-label">When
                                <input type="datetime-local" name="happened_at" value="{{ old('happened_at', now()->format('Y-m-d\TH:i')) }}" max="{{ now()->addMinutes(5)->format('Y-m-d\TH:i') }}" class="bk-input">
                                @error('happened_at') <span class="fm-error">{{ $message }}</span> @enderror
                            </label>
                            <label class="bk-label">Remind me on <small>optional</small>
                                <input type="date" name="follow_up_on" value="{{ old('follow_up_on') }}" min="{{ now()->format('Y-m-d') }}" class="bk-input">
                            </label>
                            @if ($referrals->isNotEmpty())
                                <label class="bk-label">About <small>optional</small>
                                    <select name="enquiry_id" class="bk-input">
                                        <option value="">Nothing in particular</option>
                                        @foreach ($referrals as $enquiry)
                                            <option value="{{ $enquiry->id }}" @selected((string) old('enquiry_id') === (string) $enquiry->id)>{{ $enquiry->customer->name }} · {{ Str::ucfirst($enquiry->destination) }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endif
                            <button type="submit" class="bk-btn is-main">Save</button>
                        </div>
                    </form>
                @endcan

                @if ($timeline['rows']->isEmpty())
                    <p class="dash-none">Nothing yet. Log a call, a meeting or a WhatsApp chat above, or credit them on an enquiry.</p>
                @else
                    <ol class="ct-time">
                        @foreach ($timeline['rows'] as $row)
                            @php $item = $row['item']; @endphp
                            <li class="is-{{ $row['kind'] }}">
                                <time datetime="{{ $row['at']?->toIso8601String() }}">{{ $row['at']?->format('j M') }}<small>{{ $row['at']?->format('Y') !== now()->format('Y') ? $row['at']?->format('Y') : $row['at']?->format('g:i A') }}</small></time>
                                <div class="ct-time-main">
                                    @switch($row['kind'])
                                        @case('interaction')
                                            <b>{{ $item->kind->done() }}</b>
                                            <p>{{ $item->summary }}</p>
                                            <span class="desk-context">{{ collect([$item->creator?->name, $item->enquiry ? 'about '.$item->enquiry->destination : null])->filter()->join(' · ') }}</span>
                                            @break
                                        @case('referral')
                                            <b>Referred {{ $item->customer?->name ?? 'a customer' }}</b>
                                            <p><a href="{{ route('enquiries.show', $item) }}">{{ Str::ucfirst($item->destination) }} · Enquiry #{{ $item->number }}</a></p>
                                            <span class="desk-context">{{ $item->referral_type?->label() }}{{ $item->referral_notes ? ' · '.Str::limit($item->referral_notes, 120) : '' }}</span>
                                            @break
                                        @case('booking')
                                            <b>{{ $item->status === App\Enums\BookingStatus::Cancelled ? 'Booking cancelled' : 'Booked' }}: {{ $item->customer?->name }}</b>
                                            <p><a href="{{ route('trips.show', $item->trip) }}">{{ Str::ucfirst($item->trip?->destination) }}</a> · {{ $money($item->totalSellPrice()) }}</p>
                                            @break
                                        @case('follow_up')
                                            <b>Follow-up done</b>
                                            <p>{{ $item->reason ?: 'Follow up' }}</p>
                                            @break
                                        @case('commission')
                                            <b>Commission {{ Str::lower($item->status->label()) }}: {{ $money((float) $item->amount) }}</b>
                                            <p>For {{ $item->enquiry?->customer?->name }} · {{ Str::ucfirst($item->enquiry?->destination) }}</p>
                                            @break
                                    @endswitch
                                </div>
                                @if ($row['kind'] === 'interaction')
                                    @can('update', $contact)
                                        <form method="POST" action="{{ route('contact-interactions.destroy', $item) }}" data-confirm="Remove this note from their timeline?">
                                            @csrf @method('DELETE')
                                            <button class="bk-text-btn" aria-label="Remove this note">Remove</button>
                                        </form>
                                    @endcan
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>

        <div class="bk-col">
            {{-- ============ Who they sent ============ --}}
            <section class="dash-panel is-departures" aria-labelledby="ct-sent-title">
                <x-dash.panel-head id="ct-sent-title" icon="opportunities" title="Who they sent you"
                    :sub="$referralTotal > $referrals->count() ? 'Newest '.$referrals->count().' of '.$referralTotal : null" />
                @if ($referrals->isEmpty())
                    <p class="dash-none">No enquiry credited to them yet.
                        @if ($contact->is_active) <a href="{{ route('enquiries.create', ['referrer' => App\Services\ReferrerService::choiceFor($contact)]) }}" class="bk-text-btn">Add one they referred</a> @endif</p>
                @else
                    <ul class="ct-sent">
                        @foreach ($referrals as $enquiry)
                            @php
                                $live = $enquiry->trip?->bookings->where('status', '!=', App\Enums\BookingStatus::Cancelled) ?? collect();
                                $value = $live->sum(fn ($b) => $b->totalSellPrice());
                            @endphp
                            <li>
                                <div class="ct-sent-main">
                                    <a href="{{ route('enquiries.show', $enquiry) }}" class="desk-title">{{ $enquiry->customer->name }}</a>
                                    <span class="desk-context">{{ Str::ucfirst($enquiry->destination) }} · {{ $enquiry->created_at->format('j M Y') }}</span>
                                </div>
                                <div class="ct-sent-end">
                                    @if ($live->isNotEmpty())
                                        <span class="ix-tag hue-green">Booked</span> <b>{{ $money($value) }}</b>
                                    @else
                                        <x-status-badge :color="$enquiry->status->badgeColor()" :label="$enquiry->status->label()" />
                                    @endif
                                    @if ($enquiry->commission)
                                        <span class="ix-tag hue-{{ $enquiry->commission->status->hue() }}">Commission {{ Str::lower($enquiry->commission->status->label()) }} {{ $money((float) $enquiry->commission->amount) }}</span>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($commissionsOwed > 0 || $commissionsPaid > 0)
                    <p class="ct-owed">Commission: <b>{{ $money($commissionsOwed) }}</b> owed · {{ $money($commissionsPaid) }} paid. Kept apart from profit and balances.</p>
                @endif
            </section>

            {{-- ============ Follow-ups ============ --}}
            <section class="dash-panel is-bookings" aria-labelledby="ct-fu-title">
                <x-dash.panel-head id="ct-fu-title" icon="calendar" title="Follow-ups"
                    :sub="$followUpTotal > $followUps->count() ? 'Next '.$followUps->count().' of '.$followUpTotal : null">
                    <a href="{{ route('follow-ups.index', ['q' => $contact->name]) }}">All follow-ups</a>
                </x-dash.panel-head>
                @if ($followUps->isEmpty())
                    <p class="dash-none">Nothing planned.</p>
                @else
                    <ul class="ct-list is-padded">
                        @foreach ($followUps as $followUp)
                            <li>
                                <span @class(['desk-title', 'is-late' => $followUp->isOverdue()])>{{ $followUp->due_at->isToday() ? 'Today '.$followUp->due_at->format('g:i A') : $followUp->due_at->format('D j M') }}</span>
                                <span class="desk-context">{{ $followUp->reason ?: 'Follow up' }}</span>
                                @can('update', $followUp)
                                    <form method="POST" action="{{ route('follow-ups.complete', $followUp) }}">
                                        @csrf @method('PATCH')
                                        <button class="bk-btn is-small is-done">Done</button>
                                    </form>
                                @endcan
                            </li>
                        @endforeach
                    </ul>
                @endif
                @can('update', $contact)
                    <details class="bk-fold ct-fold">
                        <summary class="bk-text-btn">+ Plan a follow-up</summary>
                        <form method="POST" action="{{ route('follow-ups.store') }}" class="bk-form">
                            @csrf
                            <input type="hidden" name="subject_type" value="contact">
                            <input type="hidden" name="subject_id" value="{{ $contact->id }}">
                            <label class="bk-label">When
                                <input type="datetime-local" name="due_at" required value="{{ $tomorrow->format('Y-m-d\TH:i') }}" class="bk-input">
                            </label>
                            <label class="bk-label">About
                                <input type="text" name="reason" maxlength="255" class="bk-input" placeholder="Ask about the March group">
                            </label>
                            <div class="bk-form-end"><button class="bk-btn is-main is-small">Save follow-up</button></div>
                        </form>
                    </details>
                @endcan
            </section>

            {{-- ============ About them ============ --}}
            <section class="ct-about" aria-labelledby="ct-about-title">
                <h3 id="ct-about-title" class="ct-h">About them</h3>
                <dl>
                    @if ($contact->preferences) <div><dt>Preferences</dt><dd>{{ $contact->preferences }}</dd></div> @endif
                    @if ($contact->commission_terms) <div><dt>Commission agreed</dt><dd>{{ $contact->commission_terms }}</dd></div> @endif
                    @if ($contact->tags) <div><dt>Tags</dt><dd class="ct-tags">@foreach ($contact->tags as $name)<a href="{{ route('contacts.index', ['tag' => $name]) }}" class="ix-tag hue-slate">{{ $name }}</a> @endforeach</dd></div> @endif
                    <div><dt>Introduced by</dt><dd>
                        @if ($contact->introducedBy) <a href="{{ route('contacts.show', $contact->introducedBy) }}">{{ $contact->introducedBy->name }}</a>@if ($contact->introduced_note), {{ $contact->introduced_note }}@endif
                        @else {{ $contact->introduced_note ?: 'Not recorded' }} @endif
                    </dd></div>
                    @if ($introducedTotal)
                        <div><dt>Introduced you to</dt><dd>
                            @foreach ($introduced as $person)<a href="{{ route('contacts.show', $person) }}">{{ $person->name }}</a>@if (! $loop->last), @endif @endforeach
                            @if ($introducedTotal > $introduced->count()) and {{ $introducedTotal - $introduced->count() }} more @endif
                        </dd></div>
                    @endif
                    <div><dt>Also in your records</dt><dd>
                        @if ($contact->customer) <a href="{{ route('customers.show', $contact->customer) }}">Customer: {{ $contact->customer->name }}</a> @endif
                        @if ($contact->supplier) <a href="{{ route('suppliers.show', $contact->supplier) }}">Supplier: {{ $contact->supplier->name }}</a> @endif
                        @if (! $contact->customer && ! $contact->supplier) Not a customer or supplier @endif
                    </dd></div>
                    <div><dt>Added</dt><dd>{{ $contact->created_at->format('j M Y') }}</dd></div>
                </dl>
                @can('update', $contact)
                    <form method="POST" action="{{ route('contacts.toggle-active', $contact) }}" class="ct-active"
                        @if ($contact->is_active) data-confirm="Mark {{ $contact->name }} inactive? They will not be offered for new referrals. Past referrals keep counting." @endif>
                        @csrf @method('PATCH')
                        <button class="bk-btn is-small {{ $contact->is_active ? '' : 'is-main' }}">{{ $contact->is_active ? 'Mark inactive' : 'Make active again' }}</button>
                    </form>
                @endcan
            </section>
        </div>
    </div>
</div>
@endsection
