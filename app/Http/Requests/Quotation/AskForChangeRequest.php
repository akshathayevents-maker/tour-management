<?php

namespace App\Http\Requests\Quotation;

use Illuminate\Foundation\Http\FormRequest;

/** What the customer wants changed, typed on their quotation link. No login: the token is the key. */
class AskForChangeRequest extends FormRequest
{
    public function rules(): array
    {
        return ['change_request' => ['required', 'string', 'max:1000']];
    }

    public function messages(): array
    {
        return [
            'change_request.required' => 'Please write what you would like to change.',
            'change_request.max' => 'Please keep it under 1,000 characters.',
        ];
    }

    /** The page sends no referrer, so "back" has to be spelled out. */
    protected function getRedirectUrl(): string
    {
        return route('quotations.public', $this->route('token')).'#answer';
    }
}
