<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Trip;
use App\Services\FormSuggestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

        return response()->json($this->suggestions->trips($this->text($request, 'q'), $request->integer('customer_id') ?: null));
    }

    public function duplicates(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Customer::class);

        return response()->json(['items' => $this->suggestions->duplicates(
            $this->text($request, 'kind'), $this->text($request, 'phone'), $this->text($request, 'name'), $request->integer('except') ?: null,
        )]);
    }

    private function text(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? mb_substr(trim($value), 0, 100) : '';
    }
}
