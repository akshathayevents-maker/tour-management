<?php

namespace App\Http\Requests\Trip;

use Illuminate\Support\Arr;

/** The same details as a new trip, plus what to bring over from the old one. */
class CopyTripRequest extends StoreTripRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->user()->can('view', $this->route('trip'));
    }

    public function rules(): array
    {
        return [
            ...Arr::except(parent::rules(), 'enquiry_id'),
            'copy_plan' => ['boolean'],
            'copy_prices' => ['boolean'],
        ];
    }
}
