<?php

namespace ThreeLeaf\ValidationEngine\Rules;

use Closure;
use InvalidArgumentException;

/**
 * A validation rule that checks if a given time falls within any of the specified time ranges.
 * Uses multiple TimeOfDayRule instances to validate against each range.
 *
 * Example usage:
 *
 * - Validate that a time falls within two ranges (09:00 to 12:00, and 14:00 to 18:00):
 *   `new TimesOfDayRule([['startTime' => '09:00', 'endTime' => '12:00'], ['startTime' => '14:00', 'endTime' => '18:00']])`
 *
 * @see TimeOfDayRule
 */
class TimesOfDayRule extends ValidationEngineRule
{
    /**
     * @var array<TimeOfDayRule> An array of TimeOfDayRule instances.
     */
    private array $timeOfDayRules = [];

    /**
     * Create a new TimesOfDayRule instance.
     *
     * @param array<array|TimeOfDayRule> $timeRanges The time ranges. Each one is a rule, or an array with
     *                                               <code>startTime</code>, <code>endTime</code> and optionally
     *                                               <code>timezone</code>.
     *
     * @throws InvalidArgumentException If a range has other names, has no start or end, or has an invalid time or timezone.
     */
    public function __construct(array $timeRanges)
    {
        /* Initialize TimeOfDayRule instances for each time range */
        foreach ($timeRanges as $timeRange) {
            if ($timeRange instanceof TimeOfDayRule) {
                $this->timeOfDayRules[] = $timeRange;
                continue;
            }

            if (!is_array($timeRange) || !array_key_exists('startTime', $timeRange) || !array_key_exists('endTime', $timeRange)) {
                throw new InvalidArgumentException('Each time range must have a startTime and an endTime.');
            }

            $unknown = TimeOfDayRule::unknownAttributes($timeRange);
            if ($unknown !== []) {
                throw new InvalidArgumentException('A time range has unknown names: ' . implode(', ', $unknown) . '.');
            }

            $this->timeOfDayRules[] = TimeOfDayRule::make($timeRange);
        }
    }

    /**
     * Validate if the given value falls within any of the specified time ranges.
     *
     * {@inheritDoc}
     *
     * @param string  $attribute The name of the attribute being validated.
     * @param mixed   $value     The date: Expected to be a Carbon instance or a date string.
     * @param Closure $fail      The Closure to call if validation fails.
     *
     * @return void
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $passes = false;

        foreach ($this->timeOfDayRules as $timeOfDayRule) {
            $failed = false;
            $timeOfDayRule->validate($attribute, $value, function () use (&$failed) {
                $failed = true;
            });

            if (!$failed) {
                $passes = true;
                break;
            }

        }

        if (!$passes) {
            $fail("The $attribute is not within any of the allowed time ranges.");
        }
    }

    /**
     * Convert the properties of the time rules into an array.
     *
     * @return array An array of the combined properties from the time rules.
     */
    public function toArray(): array
    {
        return array_map(function (TimeOfDayRule $rule) {
            return $rule->toArray();
        }, $this->timeOfDayRules);
    }
}
