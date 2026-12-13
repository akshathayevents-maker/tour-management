{{-- Moves a lead to another status. The update rules want every field, so the saved ones go along. Expects $lead, $to; the caller closes the form. --}}
@csrf
@method('PUT')
@foreach ([
    'name' => $lead->name, 'phone' => $lead->phone, 'source' => $lead->source->value, 'status' => $to->value,
    'destination' => $lead->destination, 'travel_month' => $lead->travel_month?->format('Y-m-d'),
    'travellers_count' => $lead->travellers_count, 'budget' => $lead->budget, 'notes' => $lead->notes,
] as $field => $value)
    <input type="hidden" name="{{ $field }}" value="{{ $value }}">
@endforeach
