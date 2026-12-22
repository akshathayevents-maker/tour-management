<?php

namespace App\Http\Requests\CustomerRefund;

use Illuminate\Foundation\Http\FormRequest;

class VoidCustomerRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('customerRefund')->booking);
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
