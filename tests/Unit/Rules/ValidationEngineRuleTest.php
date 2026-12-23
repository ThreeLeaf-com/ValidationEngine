<?php

namespace Tests\Unit\Rules;

use Closure;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ThreeLeaf\ValidationEngine\Rules\ValidationEngineRule;

/** Test how {@link ValidationEngineRule::make()} converts enum values. */
class ValidationEngineRuleTest extends TestCase
{
    /** Test an enum with integer values, an absent optional case and a case that is already converted. */
    #[Test]
    public function makeConvertsIntegerEnums()
    {
        $this->assertSame(Level::HIGH, LevelRule::make(['level' => 2])->level);
        $this->assertSame(Level::HIGH, LevelRule::make(['level' => Level::HIGH])->level);
        $this->assertNull(LevelRule::make(['level' => null])->level);
        $this->assertNull(LevelRule::make([])->level);
    }

    /**
     * Values that are not a case.
     *
     * @return array<string, array{int|string}>
     */
    public static function unknownValues(): array
    {
        return ['an unknown number' => [9], 'text' => ['high']];
    }

    /**
     * Test that a value that is not a case is refused by name.
     *
     * @param int|string $value The value.
     */
    #[Test]
    #[DataProvider('unknownValues')]
    public function makeRefusesUnknownValues(int|string $value)
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("The level '$value' is not a valid");

        LevelRule::make(['level' => $value]);
    }
}

/** An enum with integer values. */
enum Level: int
{
    case LOW = 1;
    case HIGH = 2;
}

/**
 * A rule with an optional enum argument.
 *
 * @property Level|null $level The level.
 */
class LevelRule extends ValidationEngineRule
{
    /**
     * Create a new rule.
     *
     * @param Level|null $level The level.
     */
    public function __construct(?Level $level = null)
    {
        $this->level = $level;
    }

    /** {@inheritDoc} */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
    }
}
