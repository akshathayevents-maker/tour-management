<?php

namespace App\Http\Controllers;

use App\Enums\ContactCategory;
use App\Http\Requests\Contact\SaveContactRequest;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Supplier;
use App\Services\ContactInsightsService;
use App\Services\FormSuggestionService;
use App\Services\OwnershipService;
use App\Services\ReferralStatsService;
use App\Services\ReferrerService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** The contact directory, one contact's page, and adding or changing a contact. */
class ContactController extends Controller
{
    public const VIEWS = [
        'active' => 'All active',
        'referring' => 'Sending work',
        'attention' => 'Need a call',
        'quiet' => 'Gone quiet',
        'inactive' => 'Inactive',
    ];

    public const SORTS = [
        'busiest' => 'Most referrals',
        'name' => 'Name',
        'oldest_contact' => 'Longest since we spoke',
        'newest' => 'Newest added',
    ];

    public function index(Request $request, ReferralStatsService $stats): View
    {
        $this->authorize('viewAny', Contact::class);

        $view = array_key_exists($request->query('view'), self::VIEWS) ? $request->query('view') : 'active';
        $sort = array_key_exists($request->query('sort'), self::SORTS) ? $request->query('sort') : 'busiest';
        $category = ContactCategory::tryFrom((string) $request->query('category'));
        $tag = is_string($request->query('tag')) ? mb_substr(mb_strtolower(trim($request->query('tag'))), 0, 30) : '';
        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 100) : '';

        $base = Contact::query()
            ->when($search !== '', fn (Builder $q) => $q->search($search))
            ->when($tag !== '', fn (Builder $q) => $q->whereJsonContains('tags', $tag))
            ->ownedBy($request->string('owner')->value());

        $inView = fn (Builder $q, string $view) => match ($view) {
            'referring' => $q->active()->hasReferred(),
            'attention' => $q->needsAttention(),
            'quiet' => $q->goneQuiet(),
            'inactive' => $q->where('is_active', false),
            default => $q->active(),
        };

        $counts = collect(self::VIEWS)->map(fn ($label, $key) => $inView((clone $base)->when($category, fn ($q) => $q->where('category', $category)), $key)->count());
        $categoryCounts = $inView(clone $base, $view)->toBase()->reorder()->groupBy('category')->selectRaw('category, count(*) as total')->pluck('total', 'category');

        $contacts = $inView((clone $base)->when($category, fn ($q) => $q->where('category', $category)), $view)
            ->with(['owner', 'customer:id,name', 'supplier:id,name'])
            ->withCount('referredEnquiries')
            ->withMin('pendingFollowUps as next_follow_up_at', 'due_at')
            ->tap(fn (Builder $q) => match ($sort) {
                'name' => $q->orderBy('name'),
                'oldest_contact' => $q->orderByRaw('last_contacted_at is not null')->orderBy('last_contacted_at'),
                'newest' => $q->latest('id'),
                default => $q->orderByDesc('referred_enquiries_count')->orderBy('name'),
            })
            ->orderBy('id')
            ->paginate(25)->withQueryString();

        return view('contacts.index', [
            'contacts' => $contacts,
            'figures' => $stats->byContact(null, $contacts->pluck('id')->all()),
            'view' => $view,
            'sort' => $sort,
            'category' => $category,
            'tag' => $tag,
            'counts' => $counts,
            'categoryCounts' => $categoryCounts,
            'everyone' => Contact::query()->count(),
            'tags' => $this->popularTags(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Contact::class);

        return view('contacts.create', [
            'cities' => app(FormSuggestionService::class)->values(Contact::class, 'city'),
            'tags' => $this->popularTags(),
            'staff' => app(OwnershipService::class)->staff(),
        ]);
    }

    public function store(SaveContactRequest $request): RedirectResponse
    {
        $contact = Contact::create($request->contactFields());

        activity()->performedOn($contact)->causedBy($request->user())->log("Contact \"{$contact->name}\" added.");

        if ($request->query('then') === 'another') {
            return redirect()->route('contacts.create')->with('status', "{$contact->name} added. Ready for the next one.");
        }

        return redirect()->route('contacts.show', $contact)->with('status', "{$contact->name} added to Contacts.");
    }

    public function show(Contact $contact, ReferralStatsService $stats, ContactInsightsService $insights): View
    {
        $this->authorize('view', $contact);

        $contact->load(['owner', 'customer', 'supplier', 'introducedBy']);

        $referrals = $contact->referredEnquiries();
        $referralTotal = (clone $referrals)->count();

        return view('contacts.show', [
            'contact' => $contact,
            'figures' => $stats->byContact(null, [$contact->id])->get($contact->id),
            'recent' => $stats->byContact(ReferralStatsService::periodStart('12m'), [$contact->id])->get($contact->id),
            'next' => $insights->nextStepFor($contact),
            'timeline' => $insights->timeline($contact),
            'referrals' => $referrals->with(['customer', 'commission', 'trip.bookings.items'])->latest('id')->limit(15)->get(),
            'referralTotal' => $referralTotal,
            'followUps' => $contact->pendingFollowUps()->orderBy('due_at')->limit(5)->get(),
            'followUpTotal' => $contact->pendingFollowUps()->count(),
            'introduced' => $contact->introduced()->orderBy('name')->limit(10)->get(),
            'introducedTotal' => $contact->introduced()->count(),
            'commissionsOwed' => (float) $contact->commissions()->where('status', 'owed')->sum('amount'),
            'commissionsPaid' => (float) $contact->commissions()->where('status', 'paid')->sum('amount'),
        ]);
    }

    public function edit(Contact $contact): View
    {
        $this->authorize('update', $contact);

        return view('contacts.edit', [
            'contact' => $contact->load(['customer', 'introducedBy']),
            'cities' => app(FormSuggestionService::class)->values(Contact::class, 'city'),
            'tags' => $this->popularTags(),
            'staff' => app(OwnershipService::class)->staff(),
        ]);
    }

    public function update(SaveContactRequest $request, Contact $contact): RedirectResponse
    {
        $contact->update($request->contactFields());

        return redirect()->route('contacts.show', $contact)->with('status', 'Contact updated.');
    }

    /** Never deleted: an inactive contact keeps every referral it made, but cannot be chosen for new ones. */
    public function toggleActive(Request $request, Contact $contact): RedirectResponse
    {
        $this->authorize('update', $contact);

        $contact->forceFill(['is_active' => ! $contact->is_active])->save();

        activity()->performedOn($contact)->causedBy($request->user())
            ->log($contact->is_active ? 'Contact made active again.' : 'Contact marked inactive.');

        return back()->with('status', $contact->is_active
            ? "{$contact->name} is active again."
            : "{$contact->name} is now inactive. Their past referrals still count.");
    }

    /** Search-as-you-type for "who referred them" and "introduced by". */
    public function lookup(Request $request, ReferrerService $referrers): JsonResponse
    {
        $this->authorize('viewAny', Contact::class);

        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 100) : '';

        if ($request->boolean('contacts_only')) {
            $query = Contact::query()->active()->when($search !== '', fn ($q) => $q->search($search))
                ->when($request->filled('except'), fn ($q) => $q->whereKeyNot((int) $request->query('except')));

            return response()->json([
                'total' => (clone $query)->count(),
                'items' => $query->orderBy('name')->limit(8)->get()->map($referrers->contactItem(...)),
            ]);
        }

        return response()->json($referrers->lookup($search));
    }

    /** "Add to contacts" on a customer's page. Opens the one that exists instead of making a second. */
    public function fromCustomer(Request $request, Customer $customer, ReferrerService $referrers): RedirectResponse
    {
        $this->authorize('view', $customer);
        $this->authorize('create', Contact::class);

        $existed = $customer->contact()->exists();
        $contact = DB::transaction(fn () => $referrers->forCustomer($customer));

        return redirect()->route('contacts.show', $contact)
            ->with('status', $existed ? "{$customer->name} is already in Contacts." : "{$customer->name} added to Contacts.");
    }

    public function fromSupplier(Request $request, Supplier $supplier, ReferrerService $referrers): RedirectResponse
    {
        $this->authorize('view', $supplier);
        $this->authorize('create', Contact::class);

        $existed = $supplier->contact()->exists();
        $contact = DB::transaction(fn () => $referrers->forSupplier($supplier));

        return redirect()->route('contacts.show', $contact)
            ->with('status', $existed ? "{$supplier->name} is already in Contacts." : "{$supplier->name} added to Contacts.");
    }

    /** The tags this company uses most, for the chips under the tag box and the filter. */
    private function popularTags(): Collection
    {
        return Contact::query()->whereNotNull('tags')->limit(500)->pluck('tags')
            ->flatten()->filter()->countBy()->sortDesc()->keys()->take(12)->values();
    }
}
