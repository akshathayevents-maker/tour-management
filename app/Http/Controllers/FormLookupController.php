<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Supplier;
use App\Models\Trip;
use App\Services\FormSuggestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Search-as-you-type answers for the new and edit forms. */
class FormLookupController extends Controller
{
    public function __construct(private FormSuggestionService $suggestions) {}

    public function customers(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Customer::class);

        return response()->json($this->suggestions->customers($this->text($request, 'q')));
    }

    public function trips(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Trip::class);

        return response()->json($this->suggestions->trips($this->text($request, 'q'), Customer::idFromKey($request->query('customer_id'))));
    }

    /** Hotels at a place, or any hotel by name. `ids` are hotels the form shows anyway: those come back as `shown`. */
    public function hotels(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Supplier::class);

        $from = $this->date($request, 'from');
        $to = $this->date($request, 'to');

        $to = $from && $to?->gte($from) ? $to : $from;
        $ids = collect($request->query('ids'))->filter(fn ($id) => is_numeric($id))->take(40)->map(fn ($id) => (int) $id)->all();

        return response()->json([
            ...$this->suggestions->hotels($this->text($request, 'place'), $this->text($request, 'q'), $from, $to),
            'shown' => $ids ? $this->suggestions->hotelsById($ids, $from, $to) : [],
        ]);
    }

    public function duplicates(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Customer::class);

        return response()->json(['items' => $this->suggestions->duplicates(
            $this->text($request, 'kind'), $this->text($request, 'phone'), $this->text($request, 'name'), match ($this->text($request, 'kind')) {
                'lead' => Lead::idFromKey($request->query('except')),
                'customer' => Customer::idFromKey($request->query('except')),
                'supplier' => Supplier::idFromKey($request->query('except')),
                'contact' => Contact::idFromKey($request->query('except')),
                default => null,
            },
        )]);
    }

    private function date(Request $request, string $key): ?Carbon
    {
        $value = $this->text($request, $key);

        return Carbon::canBeCreatedFromFormat($value, 'Y-m-d') ? Carbon::createFromFormat('!Y-m-d', $value) : null;
    }

    private function text(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? mb_substr(trim($value), 0, 100) : '';
    }
}
