<?php

namespace App\Http\Requests;

use App\Support\WhatsApp;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\RedirectResponse;

/** Number and message for a customer link. The controller checks access to the record. */
class ShareOnWhatsAppRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:30', function (string $attribute, mixed $value, Closure $fail) {
                if (! WhatsApp::number($value)) {
                    $fail('That does not look like a full phone number.');
                }
            }],
            'message' => ['required', 'string', 'max:1000'],
        ];
    }

    /** Opens WhatsApp with the message and the link typed in. */
    public function openWhatsApp(string $link): RedirectResponse
    {
        return redirect()->away(WhatsApp::link($this->validated('phone'), rtrim($this->validated('message'))."\n\n".$link));
    }
}
