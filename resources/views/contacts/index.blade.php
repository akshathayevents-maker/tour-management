@extends('layouts.app')

@section('title', 'All contacts')

@section('content')
@inject('ownership', 'App\Services\OwnershipService')
@php
    $staff = $ownership->staff();
    $keep = fn (array $change) => route('contacts.index', array_filter([...request()->only(['q', 'owner', 'tag', 'category', 'view', 'sort']), ...$change], fn ($v) => $v !== null && $v !== ''));
    $filtered = request()->anyFilled(['q', 'owner', 'tag', 'category']) || $view !== 'active';
    $money = fn (float $value) => number_format($value, 0);
@endphp

<div class="dash bk ct">
    <x-ix.head title="Contacts">
        @if ($everyone === 0)
            Agents, partners, past customers and friends who send you business.
        @else
            {{ number_format($counts['active']) }} active {{ Str::plural('contact', $counts['active']) }}.
            @if ($counts['referring']) <strong>{{ $counts['referring'] }}</strong> {{ $counts['referring'] === 1 ? 'has' : 'have' }} sent you enquiries. @endif
            @if ($counts['attention']) {{ $counts['attention'] }} not spoken to in {{ App\Models\Contact::QUIET_DAYS }} days. @endif
        @endif
        <x-slot:actions>
            @can('create', App\Models\Contact::class)
                <button type="button" class="bk-hero-btn is-main" data-dialog-open="quick-contact">Add contact</button>
                <a href="{{ route('contacts.create') }}" class="bk-hero-btn">Full form</a>
            @endcan
        </x-slot:actions>
    </x-ix.head>

    @include('contacts._tabs')

    @if ($everyone > 0)
        <nav class="ix-stages" aria-label="Show contacts">
            <x-ix.stage label="Active" :count="$counts['active']" hue="navy" :href="$keep(['view' => null])" :active="$view === 'active'" />
            <x-ix.stage label="Sending work" :count="$counts['referring']" hue="green" :href="$keep(['view' => 'referring'])" :active="$view === 'referring'" />
            <x-ix.stage label="Need a call" :count="$counts['attention']" hue="amber" :href="$keep(['view' => 'attention'])" :active="$view === 'attention'" note="{{ App\Models\Contact::QUIET_DAYS }}+ days" />
            <x-ix.stage label="Gone quiet" :count="$counts['quiet']" hue="red" :href="$keep(['view' => 'quiet'])" :active="$view === 'quiet'" note="Nothing in {{ App\Models\Contact::DORMANT_DAYS / 30 }} months" />
            <x-ix.stage label="Inactive" :count="$counts['inactive']" hue="slate" :href="$keep(['view' => 'inactive'])" :active="$view === 'inactive'" />
        </nav>

        <div class="ct-cats" role="group" aria-label="Kind of contact">
            <a href="{{ $keep(['category' => null]) }}" @if (! $category) aria-current="true" @endif>Everyone <span>{{ $categoryCounts->sum() }}</span></a>
            @foreach (App\Enums\ContactCategory::cases() as $kind)
                @if ($categoryCounts->get($kind->value) || $category === $kind)
                    <a href="{{ $keep(['category' => $kind->value]) }}" @if ($category === $kind) aria-current="true" @endif class="hue-{{ $kind->hue() }}">{{ $kind->plural() }} <span>{{ $categoryCounts->get($kind->value, 0) }}</span></a>
                @endif
            @endforeach
        </div>
    @endif

    <section class="dash-panel is-activity" aria-labelledby="contact-list" style="--cols: minmax(0, 1.6fr) minmax(0, 1fr) minmax(0, 0.9fr) minmax(0, 0.9fr) 6.5rem">
        <x-dash.panel-head id="contact-list" icon="people" :title="$filtered ? 'Matching contacts' : 'Active contacts'"
            :sub="$contacts->total() > 0 ? 'Showing '.$contacts->firstItem().' to '.$contacts->lastItem().' of '.number_format($contacts->total()) : null" />

        @if ($everyone > 0)
            <x-ix.tools :action="route('contacts.index')" placeholder="Name, organisation, city or phone" :keep="['view', 'category']" :filters="['owner', 'tag', 'sort']">
                @if ($tags->isNotEmpty())
                    <label class="bk-label">Tag
                        <select name="tag" class="bk-input" data-auto-submit>
                            <option value="">Any tag</option>
                            @foreach ($tags as $name)
                                <option value="{{ $name }}" @selected($tag === $name)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <x-ix.owner-filter :staff="$staff" />
                <label class="bk-label">Order
                    <select name="sort" class="bk-input" data-auto-submit>
                        @foreach (App\Http\Controllers\ContactController::SORTS as $key => $label)
                            <option value="{{ $key }}" @selected($sort === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </x-ix.tools>
        @endif

        @if ($contacts->isEmpty())
            <x-ix.empty :filtered="$filtered" :clear="route('contacts.index')" title="No contacts yet">
                <p>Add the agents, partners and people who send you customers. Then pick them under “Who referred them?” on each enquiry.</p>
                @can('create', App\Models\Contact::class)
                    <button type="button" class="bk-btn is-main" data-dialog-open="quick-contact">Add your first contact</button>
                @endcan
            </x-ix.empty>
        @else
            <div class="ix-cols" aria-hidden="true"><span>Contact</span><span>Business sent</span><span>Last spoke</span><span>Next follow-up</span><span></span></div>
            <div class="ct-scroll">
            @foreach ($contacts as $contact)
                @php
                    $figure = $figures->get($contact->id);
                    $quiet = $contact->isQuiet();
                    $chat = App\Support\WhatsApp::link($contact->chatNumber(), "Hello {$contact->name},");
                @endphp
                <article @class(['ix-row', 'is-off' => ! $contact->is_active])>
                    <div class="ix-who is-first">
                        <x-avatar :name="$contact->name" />
                        <div>
                            <a href="{{ route('contacts.show', $contact) }}" class="desk-title ix-link">{{ $contact->name }}</a>
                            <span class="desk-context">{{ $contact->place() ?: ($contact->phone ?: 'No details yet') }}</span>
                            <span class="ct-tags">
                                <span class="ix-tag hue-{{ $contact->category->hue() }}">{{ $contact->category->label() }}</span>
                                @if ($contact->customer) <span class="ix-tag hue-slate">Customer</span> @endif
                                @if ($contact->supplier) <span class="ix-tag hue-slate">Supplier</span> @endif
                                @unless ($contact->is_active) <span class="ix-tag hue-slate">Inactive</span> @endunless
                            </span>
                        </div>
                    </div>
                    <div class="ix-cell" data-label="Business sent">
                        @if ($figure)
                            <span class="desk-title">{{ $figure->referred }} {{ Str::plural('enquiry', $figure->referred) }}</span>
                            <span class="desk-context">{{ $figure->won }} booked{{ $figure->booked_value > 0 ? ' · '.$money($figure->booked_value) : '' }}</span>
                        @else
                            <span class="desk-context">None yet</span>
                        @endif
                    </div>
                    <div class="ix-cell" data-label="Last spoke">
                        @if ($contact->last_contacted_at)
                            <span @class(['desk-title', 'is-open' => $quiet])>{{ $contact->last_contacted_at->diffForHumans() }}</span>
                            <span class="desk-context">{{ $contact->last_contacted_at->format('j M Y') }}</span>
                        @else
                            <span class="desk-context">Never logged</span>
                        @endif
                    </div>
                    <div class="ix-cell" data-label="Next follow-up">
                        @if ($contact->next_follow_up_at)
                            @php $due = \Illuminate\Support\Carbon::parse($contact->next_follow_up_at); @endphp
                            <span @class(['desk-title', 'is-late' => $due->isPast()])>{{ $due->isToday() ? 'Today' : $due->format('j M') }}</span>
                            <span class="desk-context">{{ $due->isPast() ? 'Late' : $due->diffForHumans() }}</span>
                        @else
                            <span class="desk-context">None planned</span>
                        @endif
                    </div>
                    <div class="is-corner ix-num ct-corner">
                        <x-ix.owned :record="$contact" :staff="$staff" />
                        @if ($chat && $contact->is_active)
                            <a href="{{ $chat }}" target="_blank" rel="noopener" class="bk-btn is-small ix-above" aria-label="WhatsApp {{ $contact->name }}">WhatsApp</a>
                        @endif
                    </div>
                </article>
            @endforeach
            </div>
            @if ($contacts->hasPages()) <div class="ix-pages">{{ $contacts->links() }}</div> @endif
        @endif
    </section>
</div>

@can('create', App\Models\Contact::class) @include('contacts._quick') @endcan
@endsection
