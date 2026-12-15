<?php

namespace App\Http\Requests\Concerns;

use App\Enums\SupplierType;
use App\Enums\TransportNeed;
use App\Models\Supplier;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/** Who travels, where they stay and how they get around. All of it is optional. */
trait CollectsTravelWishes
{
    private function wishRules(): array
    {
        return [
            'is_group' => ['nullable', 'boolean'],
            // 200 is also the most a trip can hold.
            'adults' => ['nullable', 'integer', 'min:0', 'max:200'],
            'children' => ['nullable', 'integer', 'min:0', 'max:200'],
            'rooms' => ['nullable', 'integer', 'min:1', 'max:200'],
            'hotel_category' => ['nullable', 'string', 'max:100'],
            'hotel_ids' => ['nullable', 'array', 'max:20'],
            'hotel_ids.*' => ['nullable', 'integer', Rule::exists(Supplier::class, 'id')
                ->where('company_id', $this->user()->company_id)
                ->where('type', SupplierType::Hotel->value)
                ->whereNull('deleted_at')],
            'transport_required' => ['nullable', 'boolean'],
            'transport_needs' => ['nullable', 'array'],
            'transport_needs.*' => ['nullable', new Enum(TransportNeed::class)],
            'meal_plan' => ['nullable', 'string', 'max:100'],
        ];
    }

    private function wishMessages(): array
    {
        return ['hotel_ids.*.exists' => 'One of these hotels is no longer in your list. Pick again.'];
    }

    /** The enquiry's own columns, ready to save. */
    public function enquiryFields(array $except = []): array
    {
        $fields = $this->safe()->except(['hotel_ids', ...$except]);

        if (array_key_exists('is_group', $fields)) {
            $fields['is_group'] = (bool) $fields['is_group'];
        }

        // Rides only mean something once transport is needed.
        if (array_key_exists('transport_required', $fields) && ! $fields['transport_required']) {
            $fields['transport_needs'] = null;
        } elseif (array_key_exists('transport_needs', $fields)) {
            $fields['transport_needs'] = array_values(array_unique(array_filter($fields['transport_needs'] ?? []))) ?: null;
        }

        return $fields;
    }

    /** Chosen hotels, or null when the form did not ask. */
    public function hotelIds(): ?array
    {
        return $this->has('hotel_ids') ? array_values(array_unique(array_filter($this->validated('hotel_ids') ?? []))) : null;
    }
}
