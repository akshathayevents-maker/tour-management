@extends('layouts.app')

@section('title', 'Contacts')

@section('content')
@php
    $money = fn (float $value) => number_format($value, 0);
    $span = Str::lcfirst(App\Services\ReferralStatsService::PERIODS[$period]);
    $share = $allEnquiries->referred > 0 ? round($totals->referred / $allEnquiries->referred * 100) : null;
    $best = $mostReferrals->max('referred') ?: 1;
    $bestValue = $mostValue->max('booked_value') ?: 1;
@endphp

<div class="dash bk ct">
    <x-ix.head title="Contacts">
        @if ($everyone === 0)
            The agents, partners, past customers and friends who send you business. Add them once, then credit them on each enquiry.
        @elseif ($totals->referred === 0)
            {{ number_format($everyone) }} {{ Str::plural('contact', $everyone) }}. No enquiry has been credited to one {{ $span === 'all time' ? 'yet' : 'in the '.$span }}.
        @else
            <strong>{{ $totals->referred }}</strong> {{ Str::plural('enquiry', $totals->referred) }} came through your contacts {{ $span === 'all time' ? 'so far' : 'in the '.$span }}{{ $share !== null ? ', '.$share.'% of all enquiries' : '' }}.
            @if ($totals->booked_value > 0) They are worth <strong>{{ $money($totals->booked_value) }}</strong> booked. @endif
        @endif
        <x-slot:actions>
            @can('create', App\Models\Contact::class)
                <button type="button" class="bk-hero-btn is-main" data-dialog-open="quick-contact">Add contact</button>
            @endcan
            @if ($everyone > 0) <a href="{{ route('contacts.index') }}" class="bk-hero-btn">Find a contact</a> @endif
        </x-slot:actions>
    </x-ix.head>

    @include('contacts._tabs', $everyone > 0 ? ['periods' => true] : [])

    @if ($everyone === 0)
        <ol class="ct-start">
            <li>
                <span class="ct-start-n" aria-hidden="true">1</span>
                <b>Add the people who send you work.</b>
                <span>Agents, hotel managers, corporate contacts, friends.</span>
                @can('create', App\Models\Contact::class)
                    <button type="button" class="bk-btn is-small is-main" data-dialog-open="quick-contact">Add the first one</button>
                @endcan
            </li>
            <li>
                <span class="ct-start-n" aria-hidden="true">2</span>
                <b>Credit them on each enquiry.</b>
                <span>The enquiry form asks “Who referred them?”. A past customer can be picked straight away.</span>
            </li>
            <li>
                <span class="ct-start-n" aria-hidden="true">3</span>
                <b>See who brings in business.</b>
                <span>This page then shows who sends the most, who to thank and who has gone quiet.</span>
            </li>
        </ol>
        <p class="ct-start-note"><b>Contacts or customers?</b> Customers are the people who travel and pay you. Contacts are the people who send them to you. A customer who refers a friend becomes a contact too, linked to their customer record, not copied.</p>
    @else
        {{-- Figures for the period. Each one says what it counts. --}}
        <dl class="ct-metrics">
            <div>
                <dt>Referred enquiries</dt>
                <dd>{{ number_format($totals->referred) }}</dd>
                <dd class="ct-def">{{ $share !== null ? $share.'% of '.number_format($allEnquiries->referred).' enquiries' : 'No enquiries in this period' }}</dd>
            </div>
            <div>
                <dt>Turned into bookings</dt>
                <dd>{{ $totals->rate !== null ? $totals->rate.'%' : '—' }}</dd>
                <dd class="ct-def">{{ $totals->won }} won, {{ $totals->lost }} lost, {{ $totals->open }} still open</dd>
            </div>
            <div>
                <dt>Booked value</dt>
                <dd>{{ $money($totals->booked_value) }}</dd>
                <dd class="ct-def">{{ $totals->bookings }} {{ Str::plural('booking', $totals->bookings) }}, before tax</dd>
            </div>
            <div>
                <dt>Cash collected</dt>
                <dd>{{ $money($totals->collected) }}</dd>
                <dd class="ct-def">Received on those bookings, less refunds</dd>
            </div>
            <div>
                <dt>Contacts sending work</dt>
                <dd>{{ number_format($referrerCount) }}</dd>
                <dd class="ct-def">of {{ number_format($everyone) }} in Contacts</dd>
            </div>
        </dl>

        <div class="bk-grid">
            <div class="bk-col">
                {{-- ============ What to do next ============ --}}
                <section class="dash-panel is-activity" aria-labelledby="ct-next-title">
                    <x-dash.panel-head id="ct-next-title" icon="action" title="Do next"
                        :sub="$next['total'] === 0 ? null : ($next['total'] > $next['rows']->count() ? 'Showing '.$next['rows']->count().' of '.$next['total'] : $next['total'].' '.Str::plural('thing', $next['total']).' waiting')" />
                    @if ($next['rows']->isEmpty())
                        <p class="dash-none">Nothing waiting. No contact follow-ups due, nobody to thank, and everyone who sends work was spoken to in the last {{ App\Models\Contact::QUIET_DAYS }} days.</p>
                    @else
                        <ul class="ct-todo">
                            @foreach ($next['rows'] as $row)
                                @php $contact = $row['contact']; @endphp
                                <li>
                                    @if ($row['kind'] === 'follow_up')
                                        <span class="ix-tag {{ $row['late'] ? 'hue-red' : 'hue-amber' }}">{{ $row['late'] ? 'Late' : 'Today' }}</span>
                                        <div class="ct-todo-main">
                                            <a href="{{ route('contacts.show', $contact) }}" class="desk-title">{{ $contact->name }}</a>
                                            <span class="desk-context">{{ $row['followUp']->reason ?: 'Follow up' }} · due {{ $row['followUp']->due_at->format('j M, g:i A') }}</span>
                                        </div>
                                    @elseif ($row['kind'] === 'thank')
                                        <span class="ix-tag hue-green">Say thanks</span>
                                        <div class="ct-todo-main">
                                            <a href="{{ route('contacts.show', $contact) }}" class="desk-title">{{ $contact->name }}</a>
                                            <span class="desk-context">{{ $row['booking']->customer?->name }} booked {{ Str::ucfirst($row['booking']->referred_destination) }} on their word</span>
                                        </div>
                                    @else
                                        <span class="ix-tag hue-blue">Reconnect</span>
                                        <div class="ct-todo-main">
                                            <a href="{{ route('contacts.show', $contact) }}" class="desk-title">{{ $contact->name }}</a>
                                            <span class="desk-context">{{ $contact->referred_enquiries_count }} {{ Str::plural('referral', $contact->referred_enquiries_count) }} · {{ $contact->last_contacted_at ? 'last spoke '.$contact->last_contacted_at->diffForHumans() : 'never spoken to here' }}</span>
                                        </div>
                                    @endif
                                    <a href="{{ route('contacts.show', $contact) }}#next" class="bk-btn is-small">Open</a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>

                {{-- ============ How each source converts ============ --}}
                <section class="dash-panel is-opportunities ct-card" aria-labelledby="ct-sources-title">
                    <x-dash.panel-head id="ct-sources-title" icon="opportunities" title="How each source turns into bookings"
                        :sub="'Every enquiry '.($span === 'all time' ? 'so far' : 'in the '.$span).', by how they found you'" />
                    <div class="ct-card-body">
                    <p class="ct-note">Turned into bookings = won ÷ (won + lost). Open enquiries are left out until decided.</p>
                    @if ($sources->isEmpty())
                        <p class="dash-none is-flat">No enquiries in this period.</p>
                    @else
                        <div class="ct-table" role="table" aria-labelledby="ct-sources-title">
                            <div class="ct-tr is-head" role="row">
                                <span role="columnheader">Source</span><span role="columnheader" class="ix-num">Enquiries</span>
                                <span role="columnheader">Turned into bookings</span><span role="columnheader" class="ix-num">Booked value</span>
                            </div>
                            @foreach ($sources as $row)
                                <div class="ct-tr" role="row">
                                    <span role="cell" class="desk-title">{{ App\Enums\LeadSource::tryFrom((string) $row->group_label)?->label() ?? 'Not recorded' }}</span>
                                    <span role="cell" class="ix-num">{{ $row->referred }}</span>
                                    <span role="cell" class="ct-rate">
                                        @if ($row->rate === null)
                                            <span class="desk-context">{{ $row->open }} still open</span>
                                        @else
                                            <span class="ct-bar"><span style="width: {{ $row->rate }}%"></span></span><b>{{ $row->rate }}%</b>
                                            <small>{{ $row->won }} of {{ $row->won + $row->lost }}</small>
                                        @endif
                                    </span>
                                    <span role="cell" class="ix-num">{{ $money($row->booked_value) }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    </div>
                </section>

                <div class="ct-pair">
                    {{-- ============ Who needs a call ============ --}}
                    <section class="dash-panel is-action ct-card {{ $attentionCount === 0 ? 'is-clear' : '' }}" aria-labelledby="ct-attention-title">
                        <x-dash.panel-head id="ct-attention-title" icon="people" :title="'Not spoken to in '.App\Models\Contact::QUIET_DAYS.' days'"
                            :sub="$attentionCount === 0 ? 'All caught up' : number_format($attentionCount).' '.Str::plural('contact', $attentionCount)" />
                        <div class="ct-card-body">
                        @if ($attention->isEmpty())
                            <p class="dash-none is-flat">Everyone active has been spoken to recently.</p>
                        @else
                            <ul class="ct-list">
                                @foreach ($attention as $contact)
                                    <li>
                                        <a href="{{ route('contacts.show', $contact) }}" class="desk-title">{{ $contact->name }}</a>
                                        <span class="desk-context">{{ $contact->category->label() }} · {{ $contact->last_contacted_at ? $contact->last_contacted_at->diffForHumans() : 'never logged' }}</span>
                                        @if ($contact->referred_enquiries_count) <span class="ct-count">{{ $contact->referred_enquiries_count }} sent</span> @endif
                                    </li>
                                @endforeach
                            </ul>
                            @if ($attentionCount > $attention->count())
                                <a href="{{ route('contacts.index', ['view' => 'attention']) }}" class="ct-more">See all {{ $attentionCount }}</a>
                            @endif
                        @endif
                        </div>
                    </section>

                    {{-- ============ Gone quiet ============ --}}
                    <section class="dash-panel ct-card" aria-labelledby="ct-quiet-title">
                        <x-dash.panel-head id="ct-quiet-title" icon="activity" title="Used to send work, now quiet"
                            :sub="$quietCount === 0 ? 'Nobody' : number_format($quietCount).' '.Str::plural('contact', $quietCount).', nothing for '.App\Models\Contact::DORMANT_DAYS.'+ days'" />
                        <div class="ct-card-body">
                        @if ($quiet->isEmpty())
                            <p class="dash-none is-flat">Nobody who referred before has gone {{ App\Models\Contact::DORMANT_DAYS }} days without sending someone.</p>
                        @else
                            <ul class="ct-list">
                                @foreach ($quiet as $contact)
                                    <li>
                                        <a href="{{ route('contacts.show', $contact) }}" class="desk-title">{{ $contact->name }}</a>
                                        <span class="desk-context">Last referral {{ \Illuminate\Support\Carbon::parse($contact->referred_enquiries_max_created_at)->format('M Y') }}</span>
                                        <span class="ct-count">{{ $contact->referred_enquiries_count }} sent</span>
                                    </li>
                                @endforeach
                            </ul>
                            @if ($quietCount > $quiet->count())
                                <a href="{{ route('contacts.index', ['view' => 'quiet']) }}" class="ct-more">See all {{ $quietCount }}</a>
                            @endif
                        @endif
                        </div>
                    </section>
                </div>

                <section class="dash-panel is-activity ct-card ct-rank" aria-labelledby="ct-cust-title">
                    <x-dash.panel-head id="ct-cust-title" icon="people" title="Customers who referred others" :sub="$customerReferrerCount === 0 ? null : number_format($customerReferrerCount).' '.Str::plural('customer', $customerReferrerCount)" />
                    <div class="ct-card-body">
                    @if ($customerReferrers->isEmpty())
                        <p class="dash-none is-flat">No customer has referred anyone {{ $span === 'all time' ? 'yet' : 'in the '.$span }}.</p>
                    @else
                        <ul class="ct-list">
                            @foreach ($customerReferrers as $row)
                                <li>
                                    <a href="{{ route('contacts.show', $row->contact) }}" class="desk-title">{{ $row->contact->name }}</a>
                                    <span class="desk-context">{{ $row->won }} of {{ $row->referred }} booked · {{ $money($row->booked_value) }}</span>
                                    <span class="ct-count">{{ $row->referred }} sent</span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($customerReferrerCount > $customerReferrers->count())
                            <span class="ct-more is-text">Showing {{ $customerReferrers->count() }} of {{ $customerReferrerCount }}</span>
                        @endif
                    @endif
                    </div>
                </section>
            </div>

            <div class="bk-col">
                {{-- ============ Rankings ============ --}}
                <section class="dash-panel is-bookings ct-card ct-rank" aria-labelledby="ct-most-title">
                    <x-dash.panel-head id="ct-most-title" icon="people" title="Send the most enquiries" :sub="$referrerCount === 0 ? null : 'Top '.$mostReferrals->count().' of '.$referrerCount" />
                    <div class="ct-card-body">
                    @if ($mostReferrals->isEmpty())
                        <p class="dash-none is-flat">No referrals {{ $span === 'all time' ? 'yet' : 'in the '.$span }}. Pick a contact under “Who referred them?” on the enquiry form.</p>
                    @else
                        <ol>
                            @foreach ($mostReferrals as $row)
                                <li>
                                    <span class="ct-pos">{{ $loop->iteration }}</span>
                                    <div class="ct-rank-main">
                                        <a href="{{ route('contacts.show', $row->contact) }}" class="desk-title">{{ $row->contact->name }}</a>
                                        <span class="ct-bar is-thin"><span style="width: {{ round($row->referred / $best * 100) }}%"></span></span>
                                        <span class="desk-context">{{ $row->contact->category->label() }} · {{ $row->won }} booked</span>
                                    </div>
                                    <b class="ct-big">{{ $row->referred }}</b>
                                </li>
                            @endforeach
                        </ol>
                        @if ($referrerCount > $mostReferrals->count())
                            <a href="{{ route('contacts.referrals', ['period' => $period]) }}" class="ct-more">All {{ $referrerCount }} contacts who referred</a>
                        @endif
                    @endif
                    </div>
                </section>

                <section class="dash-panel is-opportunities ct-card ct-rank" aria-labelledby="ct-value-title">
                    <x-dash.panel-head id="ct-value-title" icon="payments" title="Bring in the most value" :sub="$valueCount === 0 ? null : 'Before tax, top '.$mostValue->count().' of '.$valueCount" />
                    <div class="ct-card-body">
                    @if ($mostValue->isEmpty())
                        <p class="dash-none is-flat">No referral has been booked {{ $span === 'all time' ? 'yet' : 'in the '.$span }}.</p>
                    @else
                        <ol>
                            @foreach ($mostValue as $row)
                                <li>
                                    <span class="ct-pos">{{ $loop->iteration }}</span>
                                    <div class="ct-rank-main">
                                        <a href="{{ route('contacts.show', $row->contact) }}" class="desk-title">{{ $row->contact->name }}</a>
                                        <span class="ct-bar is-thin is-gold"><span style="width: {{ round($row->booked_value / $bestValue * 100) }}%"></span></span>
                                        <span class="desk-context">{{ $row->bookings }} {{ Str::plural('booking', $row->bookings) }} · {{ $money($row->collected) }} collected</span>
                                    </div>
                                    <b class="ct-big">{{ $money($row->booked_value) }}</b>
                                </li>
                            @endforeach
                        </ol>
                        @if ($valueCount > $mostValue->count())
                            <a href="{{ route('contacts.referrals', ['period' => $period, 'sort' => 'booked_value']) }}" class="ct-more">All {{ $valueCount }}, by booked value</a>
                        @endif
                    @endif
                    </div>
                </section>

                <section class="dash-panel is-departures ct-card ct-rank" aria-labelledby="ct-dest-title">
                    <x-dash.panel-head id="ct-dest-title" icon="departures" title="Where referred customers want to go" :sub="$destinationCount === 0 ? null : number_format($destinationCount).' '.Str::plural('destination', $destinationCount)" />
                    <div class="ct-card-body">
                    @if ($destinations->isEmpty())
                        <p class="dash-none is-flat">No referred enquiries in this period.</p>
                    @else
                        <ul class="ct-list">
                            @foreach ($destinations as $row)
                                <li>
                                    <span class="desk-title">{{ Str::ucfirst($row->group_label) }}</span>
                                    <span class="desk-context">{{ $row->won }} booked{{ $row->booked_value > 0 ? ' · '.$money($row->booked_value) : '' }}</span>
                                    <span class="ct-count is-plain">{{ $row->referred }} {{ Str::plural('enquiry', $row->referred) }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($destinationCount > $destinations->count())
                            <a href="{{ route('contacts.referrals', ['period' => $period, 'by' => 'destination']) }}" class="ct-more">All {{ $destinationCount }} destinations</a>
                        @endif
                    @endif
                    </div>
                </section>
            </div>
        </div>
    @endif
</div>

@can('create', App\Models\Contact::class) @include('contacts._quick') @endcan
@endsection
