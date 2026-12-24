<?php

namespace ThreeLeaf\ValidationEngine\Rules;

use ArrayAccess;
use BackedEnum;
use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Jsonable;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;
use JsonSerializable;
use ReflectionClass;
use ReflectionException;
use ReflectionNamedType;
use Stringable;
use Throwable;
use TypeError;
use ValueError;

/**
 * Abstract class providing base functionality for validation rules.
 * Implements validation, array, and JSON interfaces, and provides magic
 * getter and setter methods for handling rule attributes dynamically.
 *
 * This class also supports basic validation check using the isValidFor() method,
 * which mimics the standard Laravel validation structure.
 *
 * @implements ValidationRule
 * @implements Arrayable
 * @implements ArrayAccess
 * @implements JsonSerializable
 * @implements Jsonable
 */
abstract class ValidationEngineRule implements ValidationRule, Arrayable, ArrayAccess, JsonSerializable, Jsonable
{
    /**
     * Array of attributes used for dynamic property handling within the rule.
     *
     * @var array
     */
    protected array $attributes = [];

    /**
     * Create a new instance of the class using an array of attributes.
     *
     * This method uses reflection to dynamically construct the class instance and set its properties.
     * The constructor arguments should match the provided attributes. The value of an enum case is converted to the
     * case, see {@link self::castAttributes()}.
     *
     * @param array $attributes The attributes to set for the rule.
     *
     * @return static A new instance of the called class.
     *
     * @throws InvalidArgumentException if the class cannot be constructed from the attributes.
     */
    public static function make(array $attributes): static
    {
        $class = static::class;
        $attributes = static::castAttributes($attributes);

        try {
            $reflection = new ReflectionClass($class);
            $constructor = $reflection->getConstructor();

            if ($constructor) {
                $params = $constructor->getParameters();
                $args = [];

                foreach ($params as $param) {
                    $name = $param->getName();
                    if (array_key_exists($name, $attributes)) {
                        $args[] = $attributes[$name];
                    } elseif ($param->isDefaultValueAvailable()) {
                        $args[] = $param->getDefaultValue();
                    } else {
                        throw new InvalidArgumentException("Missing required attribute: $name");
                    }
                }

                $instance = $reflection->newInstanceArgs($args);
            } else {
                $instance = new $class();
            }

            return $instance;
        } catch (ReflectionException $e) {
            throw new InvalidArgumentException("Unable to create instance of $class: " . $e->getMessage());
        }
    }

    /**
     * Convert each value to an enum case where the constructor needs a backed enum.
     *
     * Attributes that come from JSON contain the value of a case, for example <code>'Monday'</code>, because JSON has
     * no enums.
     *
     * @param array $attributes The attributes, by constructor parameter name.
     *
     * @return array The attributes with enum cases.
     *
     * @throws InvalidArgumentException if a value is not the value of a case.
     */
    public static function castAttributes(array $attributes): array
    {
        foreach ((new ReflectionClass(static::class))->getConstructor()?->getParameters() ?? [] as $param) {
            $name = $param->getName();
            $value = $attributes[$name] ?? null;
            $type = $param->getType();

            if ((is_string($value) || is_int($value))
                && $type instanceof ReflectionNamedType
                && !$type->isBuiltin()
                && is_subclass_of($type->getName(), BackedEnum::class)
            ) {
                try {
                    $attributes[$name] = $type->getName()::from($value);
                } catch (ValueError|TypeError) {
                    /* A TypeError means text for an enum with integer values. */
                    throw new InvalidArgumentException("The $name '$value' is not a valid {$type->getName()}.");
                }
            }
        }

        return $attributes;
    }

    /**
     * Find the attributes that are not constructor parameters.
     *
     * {@link self::make()} ignores them. The API and a stored rule refuse them, because a misspelled name otherwise gives
     * a rule with the default value. A subclass that takes other attributes in its own make() overrides this method too.
     *
     * @param array $attributes The attributes, by name.
     *
     * @return array<int|string> The unknown names.
     */
    public static function unknownAttributes(array $attributes): array
    {
        $params = (new ReflectionClass(static::class))->getConstructor()?->getParameters() ?? [];

        return array_values(array_diff(array_keys($attributes), array_map(fn($param) => $param->getName(), $params)));
    }

    /**
     * Check that the rule can calculate a time in a timezone.
     *
     * @param string $timezone The timezone to check.
     *
     * @return string The same timezone.
     *
     * @throws InvalidArgumentException if the timezone does not exist.
     */
    protected static function requireTimezone(string $timezone): string
    {
        try {
            Carbon::now($timezone);
        } catch (Throwable) {
            throw new InvalidArgumentException("The timezone '$timezone' is not valid.");
        }

        return $timezone;
    }

    /**
     * Check if an attribute exists in the attributes array.
     *
     * @param mixed $offset The offset to check for existence.
     *
     * @return bool True if the offset exists, false otherwise.
     */
    public function offsetExists(mixed $offset): bool
    {
        return isset($this->attributes[$offset]);
    }

    /**
     * Retrieve the value of an attribute from the attributes array.
     *
     * @param mixed $offset The offset to retrieve.
     *
     * @return mixed|null The value at the offset or null if it doesn't exist.
     */
    public function offsetGet(mixed $offset): mixed
    {
        return $this->attributes[$offset] ?? null;
    }

    /**
     * Set an attribute in the attributes array.
     *
     * @param mixed $offset The offset to assign the value to.
     * @param mixed $value  The value to set.
     *
     * @return void
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->attributes[$offset] = $value;
    }

    /**
     * Unset an attribute in the attributes array.
     *
     * @param mixed $offset The offset to unset.
     *
     * @return void
     */
    public function offsetUnset(mixed $offset): void
    {
        unset($this->attributes[$offset]);
    }

    /**
     * Convert the attributes to an array.
     *
     * @return array The array representation of the attributes.
     */
    public function toArray(): array
    {
        return $this->attributes;
    }

    /**
     * Convert the attributes to a format suitable for JSON serialization.
     *
     * @return array The data that should be serialized to JSON.
     */
    public function jsonSerialize(): array
    {
        return $this->attributes;
    }

    /**
     * Convert the attributes to a JSON string.
     *
     * @param int $options JSON encoding options.
     *
     * @return string JSON representation of the attributes.
     */
    public function toJson($options = 0): string
    {
        return json_encode($this->attributes, $options);
    }

    /**
     * Magic method to dynamically get an attribute.
     *
     * @param string $name The attribute name to get.
     *
     * @return mixed|null The attribute value or null if it doesn't exist.
     */
    public function __get(string $name)
    {
        return $this->attributes[$name] ?? null;
    }

    /**
     * Magic method to dynamically set an attribute.
     *
     * @param string $name  The attribute name to set.
     * @param mixed  $value The value to set.
     *
     * @return void
     */
    public function __set(string $name, mixed $value)
    {
        $this->attributes[$name] = $value;
    }

    /**
     * Validate the given attribute based on the rule.
     * This method should be implemented by concrete classes.
     *
     * @param string  $attribute The name of the attribute being validated.
     * @param mixed   $value     The value to validate.
     * @param Closure $fail      A Closure to capture failure messages.
     *
     * @return void
     */
    abstract public function validate(string $attribute, mixed $value, Closure $fail): void;

    /**
     * Check if a value passes the validation rule.
     * This mimics the Laravel validation approach where failure triggers messages.
     *
     * @param mixed $value The value to validate.
     *
     * @return bool True if the value passes validation, otherwise false.
     */
    public function isValidFor(mixed $value): bool
    {
        $failed = false;
        $message = null;

        /* Run the validate function with a generic attribute name */
        $this->validate('attribute', $value, $this->createFailClosure($failed, $message));

        return !$failed;
    }

    /**
     * Create a closure to handle validation failure.
     *
     * This closure will capture failure status and messages. It will be used in the
     * validation method to trigger the appropriate failure response.
     *
     * @param bool        $failed  A reference to a variable to capture failure status.
     * @param string|null $message A reference to a variable to capture the error message.
     *
     * @return Closure A closure that accepts an error message and updates failure state.
     */
    protected function createFailClosure(bool &$failed, ?string &$message): Closure
    {
        return function ($msg) use (&$failed, &$message) {
            $failed = true;
            $message = $msg;
        };
    }

    /**
     * Read a value as a date and time in a timezone.
     *
     * A missing value means the current time. Any other value that is not a date gives null, so that a rule can refuse it.
     *
     * @param mixed  $value    A date object, a date as text or a Unix timestamp.
     * @param string $timezone The timezone.
     *
     * @return Carbon|null The date and time, or null if the value is not a date.
     */
    protected static function dateIn(mixed $value, string $timezone): ?Carbon
    {
        if ($value === null || $value === '') {
            return Carbon::now($timezone);
        }

        if (is_bool($value)) {
            return null;
        }

        try {
            return Carbon::parse($value)->setTimezone($timezone);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Check if a value is equal to a fixed value, in type and content.
     *
     * @param mixed $fixed The fixed value.
     * @param mixed $value The value. An object that converts to text can also be equal to a text.
     *
     * @return bool True if the two are equal.
     */
    protected function equalsFixedValue(mixed $fixed, mixed $value): bool
    {
        return $value === $fixed || ($value instanceof Stringable && (string)$value === $fixed);
    }

    /**
     * Compare a value with a regular expression.
     *
     * @param string $pattern The pattern, see {@link self::isValidRegex()}.
     * @param mixed  $value   The value. A number is compared as text. As in PHP, true becomes 1, and false and null become
     *                        empty text.
     *
     * @return bool|null True for a match, false for no match, or null if PHP cannot compare the two: the value is not text,
     *                   its encoding is wrong for the pattern, or the pattern needs too many steps.
     */
    protected function matchesRegex(string $pattern, mixed $value): ?bool
    {
        if ($value !== null && !is_scalar($value) && !$value instanceof Stringable) {
            return null;
        }

        $result = @preg_match($pattern, (string)$value);

        return $result === false ? null : $result === 1;
    }

    /**
     * Check if a string is a valid regular expression.
     *
     * @param string $pattern The pattern to check
     * @return bool Whether the pattern is a valid regex
     */
    protected function isValidRegex(string $pattern): bool
    {
        if (empty($pattern)) {
            return false;
        }
        $firstChar = $pattern[0];
        // If the first character is alphanumeric, backslash, or NUL, it's not a valid delimiter
        if (ctype_alnum($firstChar) || $firstChar === '\\' || $firstChar === "\0") {
            return false;
        }

        /* PHP warns about a pattern that is not valid. A valid pattern can also fail, for example when it calls itself
         * without end, but without a warning. It stays a pattern, so that matchesRegex() reports the failure. */
        $warned = false;
        set_error_handler(function () use (&$warned): bool {
            $warned = true;

            return true;
        });
        try {
            $result = preg_match($pattern, '');
        } finally {
            restore_error_handler();
        }

        return $result !== false || !$warned;
    }
}
