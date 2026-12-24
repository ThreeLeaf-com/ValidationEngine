<?php

namespace ThreeLeaf\ValidationEngine\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use JsonException;

/**
 * Gives back the text of a JSON body that the input middleware of Laravel changed.
 *
 * <code>TrimStrings</code> and <code>ConvertEmptyStringsToNull</code> change text also deep inside an array. For a rule,
 * the results are different values, so they must change neither the parameters of a rule nor the data that a rule judges.
 */
class RawJsonBody
{
    /**
     * Get input of a request with the text as the client wrote it.
     *
     * Only the effect of these two middleware classes is undone. A value that middleware of the application set, changed
     * or removed stays, because the client must not be able to replace it. There is one exception: when the text of the
     * client, trimmed, is equal to the value that the application set, the client's text with its spaces is used. The
     * same applies to blank text of the client when the application set null. The cases look the same here.
     *
     * @param Request      $request The request.
     * @param array<mixed> $input   The input that the request has now.
     *
     * @return array<mixed> The input. The original text of form fields and of the query string is not available.
     */
    public static function restore(Request $request, array $input): array
    {
        try {
            $body = $request->isJson() ? json_decode($request->getContent(), true, flags: JSON_THROW_ON_ERROR) : null;
        } catch (JsonException) {
            $body = null;
        }

        return is_array($body) ? self::restoreValue($input, $body) : $input;
    }

    /**
     * Give a value its original text back.
     *
     * @param mixed $current  The value that the request has now.
     * @param mixed $original The value in the body.
     *
     * @return mixed The original text if the middleware of Laravel makes the current value from it, or else the current
     *               value.
     */
    private static function restoreValue(mixed $current, mixed $original): mixed
    {
        if (is_array($current) && is_array($original)) {
            foreach (array_intersect_key($current, $original) as $key => $value) {
                $current[$key] = self::restoreValue($value, $original[$key]);
            }

            return $current;
        }

        if (is_string($original) && in_array($current, self::changedForms($original), true)) {
            return $original;
        }

        return $current;
    }

    /**
     * Get the values that the middleware of Laravel can make from a text.
     *
     * @param string $text The text.
     *
     * @return array<string|null> The trimmed text, and null for a text that is empty then.
     */
    private static function changedForms(string $text): array
    {
        $trimmed = Str::trim($text);

        return $trimmed === '' ? ['', null] : [$trimmed];
    }
}
