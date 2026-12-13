<?php

namespace App\Http\Requests\ItineraryTemplate;

use App\Models\ItineraryTemplate;
use Illuminate\Foundation\Http\FormRequest;

class StoreItineraryTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', ItineraryTemplate::class);
    }

    /**
     * Activity rows left empty are not part of the plan. Their neighbours
     * keep their keys, so a message still lands on the right row.
     */
    protected function prepareForValidation(): void
    {
        $days = $this->input('days');

        if (is_array($days)) {
            $this->merge(['days' => array_map(fn ($day) => is_array($day) && is_array($day['items'] ?? null)
                ? [...$day, 'items' => array_filter($day['items'], fn ($item) => ! is_array($item) || collect($item)->contains(fn ($value) => filled($value)))]
                : $day, $days)]);
        }
    }

    public function messages(): array
    {
        return [
            'days.required' => 'Add at least one day.',
            'days.*.items.*.title.required' => 'Say what happens here.',
            'days.*.items.*.time.date_format' => 'Use a time like 14:30.',
        ];
    }

    public function rules(): array
    {
        return [
            'destination' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],

            'days' => ['required', 'array', 'min:1'],
            'days.*' => ['array'],
            'days.*.day_number' => ['required', 'integer', 'min:1', 'max:365', 'distinct'],
            'days.*.notes' => ['nullable', 'string', 'max:2000'],
            'days.*.items' => ['nullable', 'array'],
            'days.*.items.*' => ['array'],
            'days.*.items.*.title' => ['required', 'string', 'max:255'],
            'days.*.items.*.time' => ['nullable', 'date_format:H:i'],
            'days.*.items.*.notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
