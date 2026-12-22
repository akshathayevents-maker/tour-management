<?php

namespace App\Http\Requests\CustomerRefund;

use App\Enums\PaymentMethod;
use App\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCustomerRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('booking'));
    }

    public function rules(): array
    {
        return [
            'refund_amount' => ['required', 'numeric', 'min:0.01'],
            'refunded_at' => ['required', 'date', 'before_or_equal:today'],
            'refund_method' => ['required', Rule::enum(PaymentMethod::class)],
            'refund_reference' => ['nullable', 'string', 'max:255'],
            'refund_reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'refund_amount.required' => 'Type how much you gave back.',
            'refund_method.required' => 'Choose how you gave it back.',
            'refunded_at.before_or_equal' => 'Note a refund once it is given, not before.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            /** @var Booking $booking */
            $booking = $this->route('booking');
            $kept = $booking->totalPaid();

            if ($this->filled('refund_amount') && is_numeric($this->input('refund_amount')) && (float) $this->input('refund_amount') > $kept) {
                $validator->errors()->add('refund_amount', $kept > 0
                    ? 'You can give back at most '.number_format($kept, 2).': that is all they have paid.'
                    : 'Nothing has been paid on this booking, so there is nothing to give back.');
            }
        });
    }

    /** The fields as the refund stores them. */
    public function refund(): array
    {
        return [
            'amount' => $this->validated('refund_amount'),
            'refunded_at' => $this->validated('refunded_at'),
            'method' => $this->validated('refund_method'),
            'reference' => $this->validated('refund_reference'),
            'reason' => $this->validated('refund_reason'),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return parent::getRedirectUrl().'#give-back';
    }
}
