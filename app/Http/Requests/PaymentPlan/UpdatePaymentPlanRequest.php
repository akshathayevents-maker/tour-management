<?php

namespace App\Http\Requests\PaymentPlan;

use App\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdatePaymentPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('booking'));
    }

    protected function prepareForValidation(): void
    {
        // Rows left empty are simply not part of the plan.
        $this->merge(['instalments' => collect($this->input('instalments'))
            ->filter(fn ($row) => is_array($row) && (filled($row['amount'] ?? null) || filled($row['due_on'] ?? null)))
            ->values()->all()]);
    }

    public function rules(): array
    {
        return [
            'instalments' => ['array', 'max:12'],
            'instalments.*.label' => ['nullable', 'string', 'max:60'],
            'instalments.*.amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'instalments.*.due_on' => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function messages(): array
    {
        return [
            'instalments.*.amount.*' => 'Payment :position needs an amount above zero.',
            'instalments.*.due_on.*' => 'Payment :position needs a due date.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            /** @var Booking $booking */
            $booking = $this->route('booking');
            $planned = round((float) collect($this->input('instalments'))->sum(fn ($row) => is_numeric($row['amount'] ?? null) ? (float) $row['amount'] : 0), 2);
            $total = round($booking->totalSellPrice(), 2);

            if ($planned > $total) {
                $validator->errors()->add('instalments', 'These payments add up to '.number_format($planned, 2).', more than the booking total of '.number_format($total, 2).'.');
            }
        }];
    }
}
