<?php

namespace ThreeLeaf\ValidationEngine\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use JsonException;
use JsonSerializable;
use stdClass;
use ThreeLeaf\ValidationEngine\Models\Rule;

/**
 * Casts the parameters of a {@link Rule} between a PHP array and a JSON object.
 *
 * It differs from the Laravel <code>json</code> cast in these ways:
 *
 * - The JSON is always an object. Laravel writes an empty array as <code>[]</code>; this cast writes <code>{}</code>.
 * - It reads and accepts a JSON-encoded string. In version 2.x the documented way to create a rule encoded the
 *   parameters twice, so the column of such a row holds a JSON string that contains the object.
 *
 * @implements CastsAttributes<array, array|string|null>
 */
class ParametersCast implements CastsAttributes, SerializesCastableAttributes
{
    /** @var bool True, so that a rule gives an array immediately after it gets an object. Eloquent otherwise returns the object. */
    public bool $withoutObjectCaching = true;

    /**
     * Get the parameters from the stored JSON.
     *
     * A value that does not contain an object is returned as it is, so that it can be seen and corrected.
     * {@link Rule::instantiateRule()} refuses it.
     *
     * @param Model  $model      The rule.
     * @param string $key        The name of the attribute.
     * @param mixed  $value      The stored JSON.
     * @param array  $attributes The stored attributes of the rule.
     *
     * @return mixed The parameters, by name.
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        /* Null means that the query did not select the column, which does not accept null. That is not an empty object. */
        $parameters = $value === null ? null : self::decode($value);

        if (is_string($parameters)) {
            /* A row from version 2.x. */
            $decoded = self::decode($parameters);
            $parameters = is_array($decoded) ? $decoded : $parameters;
        }

        return $parameters;
    }

    /**
     * Check that a value is a set of named parameters.
     *
     * @param mixed $parameters The decoded value.
     *
     * @return bool True for an empty array and for an array with names as keys.
     */
    public static function isNamed(mixed $parameters): bool
    {
        return is_array($parameters) && ($parameters === [] || !array_is_list($parameters));
    }

    /**
     * Decode a JSON text.
     *
     * An exception, unlike a null result, does not leave an error in <code>json_last_error()</code>. Laravel reads that
     * error when it encodes a response.
     *
     * @param string $json The text.
     *
     * @return mixed The decoded value, or the text itself if it is not JSON.
     */
    private static function decode(string $json): mixed
    {
        try {
            return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $json;
        }
    }

    /**
     * Encode the parameters as one JSON object.
     *
     * @param Model  $model      The rule.
     * @param string $key        The name of the attribute.
     * @param mixed  $value      The parameters: an array with names as keys, an object that converts to one, a JSON object
     *                           as a string, or null for none.
     * @param array  $attributes The stored attributes of the rule.
     *
     * @return string The JSON to store.
     *
     * @throws InvalidArgumentException If the value is not a set of named parameters.
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        $parameters = match (true) {
            is_string($value) => self::decode($value),
            $value instanceof Arrayable => $value->toArray(),
            $value instanceof JsonSerializable, $value instanceof stdClass => self::decode(self::encode($value)),
            default => $value ?? [],
        };

        if (!self::isNamed($parameters)) {
            throw new InvalidArgumentException("The $key must be a JSON object, with the constructor parameter names as keys.");
        }

        return self::encode((object)$parameters);
    }

    /**
     * Encode a value as JSON text.
     *
     * A number such as 1.0 keeps its type, because the list rules compare types.
     *
     * @param object $value The value.
     *
     * @return string The JSON text.
     *
     * @throws InvalidArgumentException If JSON cannot express the value.
     */
    private static function encode(object $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException("The parameters contain a value that JSON cannot express: {$exception->getMessage()}", previous: $exception);
        }
    }

    /**
     * Get the value for the array and JSON forms of the rule.
     *
     * An empty array becomes an object, because PHP encodes an empty array as a JSON list.
     *
     * @param Model  $model      The rule.
     * @param string $key        The name of the attribute.
     * @param mixed  $value      The parameters.
     * @param array  $attributes The stored attributes of the rule.
     *
     * @return mixed The parameters.
     */
    public function serialize(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        return $value === [] ? (object)[] : $value;
    }
}
