<?php

namespace ThreeLeaf\ValidationEngine\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Checks that a text is valid UTF-8 and has no NUL character.
 *
 * A form can contain other bytes. A database refuses them, or stores a row that the API cannot encode as JSON. PostgreSQL
 * stores only the part of a text before a NUL character.
 */
class Utf8Text implements ValidationRule
{
    /** {@inheritDoc} */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && !self::isStorable($value)) {
            $fail("The $attribute must be valid UTF-8 text without NUL characters.");
        }
    }

    /**
     * Check that every supported database can hold a text.
     *
     * @param string $text The text.
     *
     * @return bool True if the text is valid UTF-8 without a NUL character.
     */
    public static function isStorable(string $text): bool
    {
        return mb_check_encoding($text, 'UTF-8') && !str_contains($text, "\0");
    }
}
