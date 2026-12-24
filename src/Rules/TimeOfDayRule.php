<?php

namespace ThreeLeaf\ValidationEngine\Rules;

use Closure;
use InvalidArgumentException;

/**
 * A validation rule that checks if a given time falls within a specified time range,
 * allowing setting a specific timezone for the validation.
 *
 * @property string $startTime The start time in HH:MM format
 * @property string $endTime   The end time in HH:MM format
 * @property string $timezone  The timezone to be used for validation
 *
 * Example usage:
 *
 * - Validate a time range from 09:00 to 17:00 in UTC:
 *   `new TimeOfDayRule('09:00', '17:00', 'UTC')`
 */
class TimeOfDayRule extends ValidationEngineRule
{
    /**
     * Create a new TimeOfDayRule instance.
     *
     * @param string|null $startTime The start time in HH:MM format, defaults to '00:00'
     * @param string|null $endTime   The end time in HH:MM format, defaults to '23:59'
     * @param string|null $timezone  The timezone to be used for validation, defaults to 'UTC'
     *
     * @throws InvalidArgumentException If a time is not in HH:MM format, or the timezone does not exist.
     */
    public function __construct(?string $startTime = null, ?string $endTime = null, ?string $timezone = null)
    {
        $this->startTime = $startTime === null || trim($startTime) === '' ? '00:00' : self::requireTime($startTime);
        $this->endTime = $endTime === null || trim($endTime) === '' ? '23:59' : self::requireTime($endTime);
        $this->timezone = $timezone === null || trim($timezone) === '' ? 'UTC' : self::requireTimezone($timezone);
    }

    /**
     * Validate if the given time falls within the allowed time range.
     *
     * {@inheritDoc}
     *
     * @param string  $attribute The name of the attribute being validated
     * @param mixed   $value     The value to validate, expected to be a Carbon instance or date string
     * @param Closure $fail      The Closure to call if validation fails
     *
     * @return void
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $date = self::dateIn($value, $this->timezone);
        if ($date === null) {
            $fail("The $attribute is not in a valid time format.");
            return;
        }

        $currentTime = $date->format('H:i');

        /* Trigger failure if the time is outside the allowed window */
        if ($currentTime < $this->startTime || $currentTime > $this->endTime) {
            $fail("The $attribute is not within the allowed time window from $this->startTime to $this->endTime.");
        }
    }

    /**
     * Check a time, and give it the two-digit form.
     *
     * The rule compares times as text, and text puts <code>9:00</code> after <code>23:00</code>.
     *
     * @param string $time The time, for example <code>9:00</code> or <code>09:00</code>.
     *
     * @return string The time in HH:MM format.
     *
     * @throws InvalidArgumentException If the text is not a time from 00:00 to 23:59.
     */
    private static function requireTime(string $time): string
    {
        if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/D', trim($time), $parts)) {
            throw new InvalidArgumentException("The time '$time' is not valid. Use the format HH:MM, from 00:00 to 23:59.");
        }

        return str_pad($parts[1], 2, '0', STR_PAD_LEFT) . ':' . $parts[2];
    }
}
