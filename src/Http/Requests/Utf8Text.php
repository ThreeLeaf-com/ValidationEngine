<?php

namespace ThreeLeaf\ValidationEngine\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Checks that a text is valid UTF-8.
 *
 * A form can contain other bytes. A database refuses them, or stores a row that the API cannot encode as JSON.
 */
class Utf8Text implements ValidationRule
{
    /** {@inheritDoc} */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && !mb_check_encoding($value, 'UTF-8')) {
            $fail("The $attribute must be valid UTF-8 text.");
        }
    }
}
