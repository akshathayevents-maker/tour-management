<?php

namespace App\Rules;

use App\Support\Gst;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A 15-character Indian GST number, e.g. 33ABCDE1234F1Z5. */
class Gstin implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            return;
        }

        if (! is_string($value) || ! Gst::isValid($value)) {
            $fail('That is not a GST number. It has 15 letters and digits, like 33ABCDE1234F1Z5.');
        }
    }
}
