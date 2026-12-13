<?php

namespace App\Http\Controllers;

use App\Http\Requests\Traveller\UpdateTravellerRequest;
use App\Models\Traveller;
use App\Models\Trip;
use App\Services\TravellerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** People going on a trip. Used from both the trip and the booking page. */
class TravellerController extends Controller
{
    public function __construct(private TravellerService $travellers) {}

    /** Adds names, one per line. Details are filled in afterwards. */
    public function store(Request $request, Trip $trip): RedirectResponse
    {
        $this->authorize('update', $trip);

        $validated = $request->validate(['names' => ['required', 'string', 'max:5000']], ['names.required' => 'Enter at least one name.']);
        $names = collect(preg_split('/\R/u', $validated['names']))->map(fn (string $name) => trim($name))->filter()->values();

        if ($names->contains(fn (string $name) => mb_strlen($name) > 255)) {
            throw ValidationException::withMessages(['names' => 'One of the names is too long. Put each person on their own line.']);
        }

        $this->guardSize($trip, $names->count());
        $this->travellers->add($trip, $names->map(fn (string $name) => ['name' => $name])->all());
        $this->record($trip, $names->count() === 1 ? "Traveller \"{$names[0]}\" added." : "{$names->count()} travellers added.");

        return $this->done($names->count() === 1 ? 'Traveller added.' : "{$names->count()} travellers added.");
    }

    /** Adds someone from one of the same customer's earlier trips, details included. */
    public function copy(Request $request, Trip $trip): RedirectResponse
    {
        $this->authorize('update', $trip);

        $source = Traveller::query()
            ->whereHas('trip', fn ($query) => $query->where('customer_id', $trip->customer_id))
            ->findOrFail($request->integer('copy_from'));

        $this->guardSize($trip, 1);
        $this->travellers->add($trip, [$source->only(TravellerService::DETAILS)]);
        $this->record($trip, "Traveller \"{$source->name}\" added from an earlier trip.");

        return $this->done("{$source->name} added with their saved details.");
    }

    public function update(UpdateTravellerRequest $request, Traveller $traveller): RedirectResponse
    {
        $this->travellers->update($traveller, $request->safe()->except('is_lead'), $request->boolean('is_lead'));
        $this->record($traveller->trip, "Traveller \"{$traveller->name}\" updated.");

        return $this->done("{$traveller->name} saved.");
    }

    public function destroy(Traveller $traveller): RedirectResponse
    {
        $this->authorize('update', $traveller->trip);

        $this->travellers->remove($traveller);
        $this->record($traveller->trip, "Traveller \"{$traveller->name}\" removed.");

        return $this->done("{$traveller->name} removed.");
    }

    private function guardSize(Trip $trip, int $adding): void
    {
        if ($trip->travellers()->count() + $adding > TravellerService::MAX) {
            throw ValidationException::withMessages(['names' => 'A trip can list up to '.TravellerService::MAX.' travellers.']);
        }
    }

    /** Never log document numbers or birth dates: activity is shown widely. */
    private function record(Trip $trip, string $event): void
    {
        activity()->performedOn($trip)->causedBy(request()->user())->log($event);
    }

    private function done(string $message): RedirectResponse
    {
        return back()->withFragment('travellers')->with('status', $message);
    }
}
