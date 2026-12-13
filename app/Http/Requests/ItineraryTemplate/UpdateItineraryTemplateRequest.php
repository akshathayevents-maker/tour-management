<?php

namespace App\Http\Requests\ItineraryTemplate;

/** Same fields as a new template; only who may save differs. */
class UpdateItineraryTemplateRequest extends StoreItineraryTemplateRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('itineraryTemplate'));
    }
}
