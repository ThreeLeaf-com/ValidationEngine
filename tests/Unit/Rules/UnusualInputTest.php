<?php

namespace Tests\Unit\Rules;

use Carbon\Carbon;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use ThreeLeaf\ValidationEngine\Enums\DayOfWeek;
use ThreeLeaf\ValidationEngine\Rules\DayOfWeekRule;
use ThreeLeaf\ValidationEngine\Rules\DaysOfWeekRule;
use ThreeLeaf\ValidationEngine\Rules\DayTimeRule;
use ThreeLeaf\ValidationEngine\Rules\EnumRule;
use ThreeLeaf\ValidationEngine\Rules\NoneOfRule;
use ThreeLeaf\ValidationEngine\Rules\OneOfRule;
use ThreeLeaf\ValidationEngine\Rules\TimeOfDayRule;
use ThreeLeaf\ValidationEngine\Rules\TimesOfDayRule;
use ThreeLeaf\ValidationEngine\Rules\ValidationEngineRule;
use UnitEnum;

/** Test that each rule class refuses a value that it cannot evaluate. */
class UnusualInputTest extends TestCase
{
    /** {@inheritDoc} */
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * Patterns, and values that PHP cannot compare with them.
     *
     * @return array<string, array{string, mixed}>
     */
    public static function incomparableValues(): array
    {
        return [
            'text with a wrong encoding' => ['/bogus/u', "\xFF"],
            'too many steps' => ['/^(?:a+)+$/', str_repeat('a', 60) . 'b'],
            'a pattern that calls itself without end' => ['/(?R)|evil/', 'evil'],
            'a list' => ['/bogus/', ['bogus']],
            'an object' => ['/bogus/', new stdClass()],
        ];
    }

    /**
     * Test that both list rules refuse a value that cannot be compared with a pattern.
     *
     * @param string $pattern The pattern.
     * @param mixed  $value   The value.
     */
    #[Test]
    #[DataProvider('incomparableValues')]
    public function valueThatCannotBeComparedIsRefused(string $pattern, mixed $value): void
    {
        $settings = ['pcre.jit' => ini_set('pcre.jit', '0'), 'pcre.backtrack_limit' => ini_set('pcre.backtrack_limit', '1000')];

        try {
            $this->assertFalse((new NoneOfRule([$pattern]))->isValidFor($value));
            $this->assertFalse((new NoneOfRule(['other', $pattern]))->isValidFor($value));
            $this->assertFalse((new OneOfRule([$pattern]))->isValidFor($value));
        } finally {
            array_walk($settings, fn($setting, $name) => ini_set($name, $setting));
        }
    }

    /** Test that a value which is not text can still be equal to an entry beside a pattern. */
    #[Test]
    public function listCanBeAnAllowedValueBesideAPattern(): void
    {
        $this->assertTrue((new OneOfRule(['/^C/', ['nested']]))->isValidFor(['nested']));
    }

    /** Test that numbers, booleans and missing values are compared with a pattern as the text that PHP makes of them. */
    #[Test]
    public function otherSimpleValuesAreComparedAsText(): void
    {
        $this->assertTrue((new OneOfRule(['/^1$/D']))->isValidFor(true));
        $this->assertTrue((new OneOfRule(['/^$/D']))->isValidFor(false));
        $this->assertTrue((new NoneOfRule(['/bogus/']))->isValidFor(false));
        $this->assertFalse((new NoneOfRule(['/^12/']))->isValidFor(123));
        $this->assertTrue((new NoneOfRule(['/^12/']))->isValidFor(312));
        $this->assertTrue((new NoneOfRule(['/^12/']))->isValidFor(null));
        $this->assertFalse((new NoneOfRule(['/^$/']))->isValidFor(null));
        $this->assertTrue((new OneOfRule(['/^12/']))->isValidFor(123));
        $this->assertTrue((new OneOfRule(['/^12/']))->isValidFor(Carbon::parse('1200-01-01')));
    }

    /** Test that an object which converts to text is compared as text. */
    #[Test]
    public function textObjectIsComparedAsText(): void
    {
        $this->assertFalse((new NoneOfRule(['admin']))->isValidFor(new HtmlString('admin')));
        $this->assertTrue((new NoneOfRule(['admin']))->isValidFor(new HtmlString('user')));
        $this->assertTrue((new OneOfRule(['admin']))->isValidFor(new HtmlString('admin')));
    }

    /** Test that a check of a pattern leaves the error handler of the application in place. */
    #[Test]
    public function errorHandlerIsRestored(): void
    {
        $handler = fn() => true;
        set_error_handler($handler);

        try {
            $this->assertFalse((new NoneOfRule(['/[/']))->isValidFor('/[/'), 'A pattern that is not valid is a fixed text.');
            $this->assertSame($handler, set_error_handler(null));
            restore_error_handler();
        } finally {
            restore_error_handler();
        }
    }

    /** Test the documented reading of text in brackets, and the documented way to mean the text itself. */
    #[Test]
    public function textInBracketsIsAPattern(): void
    {
        $this->assertTrue((new OneOfRule(['[a]']))->isValidFor('banana'));
        $this->assertFalse((new OneOfRule(['/^\[a\]$/D']))->isValidFor('banana'));
        $this->assertTrue((new OneOfRule(['/^\[a\]$/D']))->isValidFor('[a]'));
    }

    /** Test that a time without a leading zero is compared as a time. */
    #[Test]
    public function timeWithOneDigitIsComparedAsATime(): void
    {
        $morning = new TimeOfDayRule('7:30', '9:00');
        $this->assertSame(['07:30', '09:00'], [$morning->startTime, $morning->endTime]);

        foreach ([$morning, new DayTimeRule(startTime: '7:30', endTime: '9:00'), TimesOfDayRule::make(['timeRanges' => [['startTime' => '7:30', 'endTime' => ' 9:00 ']]])] as $rule) {
            $this->assertTrue($rule->isValidFor('2026-09-07 07:30:00'));
            $this->assertTrue($rule->isValidFor('2026-09-07 09:00:59'));
            $this->assertFalse($rule->isValidFor('2026-09-07 07:29:59'));
            $this->assertFalse($rule->isValidFor('2026-09-07 09:01:00'));
            $this->assertFalse($rule->isValidFor('2026-09-07 23:00:00'));
        }
    }

    /**
     * Text that is not a time in HH:MM format.
     *
     * @return array<string, array{string}>
     */
    public static function invalidTimes(): array
    {
        return [
            'a word' => ['noon'],
            'a 12-hour time' => ['9am'],
            'no minutes' => ['9'],
            'one digit for the minutes' => ['09:5'],
            'seconds' => ['09:00:00'],
            'hour 24' => ['24:00'],
            'minute 60' => ['09:60'],
            'negative' => ['-9:00'],
            'text after a line end' => ["09:00\nx"],
        ];
    }

    /**
     * Test that a rule with an invalid start or end is not built.
     *
     * @param string $time The text.
     */
    #[Test]
    #[DataProvider('invalidTimes')]
    public function invalidTimeIsRefused(string $time): void
    {
        $builders = [
            fn() => new TimeOfDayRule(startTime: $time),
            fn() => new TimeOfDayRule(endTime: $time),
            fn() => new DayTimeRule(endTime: $time),
            fn() => new TimesOfDayRule([['startTime' => '09:00', 'endTime' => $time]]),
        ];

        foreach ($builders as $build) {
            try {
                $build();
                $this->fail('The time should be refused.');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString("The time '$time' is not valid", $exception->getMessage());
            }
        }
    }

    /** Test that a time range does not need a timezone, and that a misspelled name in it is refused. */
    #[Test]
    public function timeRangeNamesAreChecked(): void
    {
        $rule = new TimesOfDayRule([['startTime' => '09:00', 'endTime' => '17:00']]);
        $this->assertTrue($rule->isValidFor('2026-09-07 10:00:00 UTC'));

        $refused = [
            'timezon' => ['startTime' => '09:00', 'endTime' => '17:00', 'timezon' => 'Asia/Tokyo'],
            'must have a startTime and an endTime' => ['endTime' => '17:00'],
            'must have a startTime and' => ['startTime' => '09:00'],
            'Each time range' => '09:00',
        ];
        foreach ($refused as $message => $range) {
            try {
                new TimesOfDayRule([$range]);
                $this->fail("The range should be refused: $message");
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString($message, $exception->getMessage());
            }
        }
    }

    /**
     * Rules for Monday 09:00 to 17:00 in Tokyo, which is nine hours ahead of UTC.
     *
     * @return array<string, array{ValidationEngineRule, string, string}>
     */
    public static function timezoneRules(): array
    {
        $range = ['startTime' => '09:00', 'endTime' => '17:00', 'timezone' => 'Asia/Tokyo'];

        return [
            'TimeOfDayRule' => [TimeOfDayRule::make($range), '2026-09-07 01:00:00 UTC', '2026-09-07 10:00:00 UTC'],
            'TimesOfDayRule' => [new TimesOfDayRule([$range]), '2026-09-07 01:00:00 UTC', '2026-09-07 10:00:00 UTC'],
            'DayTimeRule' => [
                DayTimeRule::make($range + ['dayOfWeek' => 'Monday']),
                '2026-09-07 01:00:00 UTC',
                '2026-09-07 10:00:00 UTC',
            ],
            'DayOfWeekRule' => [
                new DayOfWeekRule(DayOfWeek::MONDAY, 'Asia/Tokyo'),
                '2026-09-06 16:00:00 UTC',
                '2026-09-07 16:00:00 UTC',
            ],
            'DaysOfWeekRule' => [
                new DaysOfWeekRule([DayOfWeek::MONDAY], 'Asia/Tokyo'),
                '2026-09-06 16:00:00 UTC',
                '2026-09-07 16:00:00 UTC',
            ],
        ];
    }

    /**
     * Test that a given time and the current time are compared in the timezone of the rule.
     *
     * @param ValidationEngineRule $rule   The rule.
     * @param string               $passes A time that the rule accepts in its timezone.
     * @param string               $fails  A time that the rule accepts in UTC only.
     */
    #[Test]
    #[DataProvider('timezoneRules')]
    public function timeIsComparedInTheTimezoneOfTheRule(ValidationEngineRule $rule, string $passes, string $fails): void
    {
        $this->assertTrue($rule->isValidFor($passes));
        $this->assertFalse($rule->isValidFor($fails));

        Carbon::setTestNow($passes);
        $this->assertTrue($rule->isValidFor(null));
        Carbon::setTestNow($fails);
        $this->assertFalse($rule->isValidFor(null));
    }

    /**
     * Allowed cases with the value 0, and the inputs that mean them.
     *
     * @return array<string, array{UnitEnum, mixed}>
     */
    public static function zeroCases(): array
    {
        return [
            'number' => [NumberForTest::ZERO, 0],
            'number as text' => [NumberForTest::ZERO, '0'],
            'text' => [TextForTest::ZERO, '0'],
        ];
    }

    /**
     * Test that a case with the value 0 can be allowed and matched.
     *
     * @param NumberForTest|TextForTest $case  The case.
     * @param mixed                     $value The value.
     */
    #[Test]
    #[DataProvider('zeroCases')]
    public function zeroIsAnEnumValue(NumberForTest|TextForTest $case, mixed $value): void
    {
        $rule = new EnumRule($case::class, [$value]);

        $this->assertSame([$case], $rule->allowedValues);
        $this->assertTrue($rule->isValidFor($value));
        $this->assertFalse($rule->isValidFor(1));
        $this->assertFalse((new EnumRule($case::class, [$case::ONE]))->isValidFor($value));
    }

    /** Test that a value which PHP only converts to 0 or 1 is not a case. */
    #[Test]
    public function emptyValueAndBooleanAreNotEnumValues(): void
    {
        $rule = new EnumRule(NumberForTest::class, NumberForTest::cases());

        foreach ([null, '', false, true, [], [0]] as $value) {
            $this->assertFalse($rule->isValidFor($value), json_encode($value));
        }
    }

    /** Test that an enum with integer values accepts the integer and its plain decimal text only. */
    #[Test]
    public function integerEnumAcceptsPlainIntegersOnly(): void
    {
        $rule = new EnumRule(NumberForTest::class, NumberForTest::cases());

        foreach ([0, 1, -5, '0', '1', '-5'] as $value) {
            $this->assertTrue($rule->isValidFor($value), var_export($value, true));
        }

        $refused = [
            1.0, 1.5, 0.0, '1.0', '1.5', ' 1', '1 ', "1\n", '1e0', '01', '+1', '-0', '-05', '0x1', '2', 2, '99999999999999999999',
        ];
        foreach ($refused as $value) {
            $this->assertFalse($rule->isValidFor($value), var_export($value, true));

            try {
                new EnumRule(NumberForTest::class, [$value]);
                $this->fail('The allowed value should be refused: ' . var_export($value, true));
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('is not a valid instance', $exception->getMessage());
            }
        }
    }

    /** Test that the text of an enum with text values is compared as it is. */
    #[Test]
    public function textEnumComparesTheWholeText(): void
    {
        $rule = new EnumRule(TextForTest::class, TextForTest::cases());

        $this->assertTrue($rule->isValidFor('1'));
        $this->assertTrue($rule->isValidFor(1));
        $this->assertFalse($rule->isValidFor('01'));
        $this->assertFalse($rule->isValidFor(' 1'));
    }

    /**
     * Rules that need a date.
     *
     * @return array<string, array{ValidationEngineRule}>
     */
    public static function dateRules(): array
    {
        return [
            'DayOfWeekRule' => [new DayOfWeekRule(DayOfWeek::ALL)],
            'DaysOfWeekRule' => [new DaysOfWeekRule()],
            'DayTimeRule' => [new DayTimeRule()],
            'TimeOfDayRule' => [new TimeOfDayRule()],
            'TimesOfDayRule' => [new TimesOfDayRule([new TimeOfDayRule()])],
        ];
    }

    /**
     * Test that a value which is not a date fails without an error, and that a missing value means now.
     *
     * @param ValidationEngineRule $rule A rule that accepts every date.
     */
    #[Test]
    #[DataProvider('dateRules')]
    public function valueThatIsNotADateIsRefused(ValidationEngineRule $rule): void
    {
        foreach (['not a date', '2026-13-45', '0', ' ', true, false, [], ['2026-09-07'], new stdClass()] as $value) {
            $this->assertFalse($rule->isValidFor($value), json_encode($value));
        }

        foreach (['2026-09-07 10:00:00', 1788775200, Carbon::parse('2026-09-07'), null, ''] as $value) {
            $this->assertTrue($rule->isValidFor($value), json_encode($value));
        }
    }

    /** Test that a missing value is compared as the current day and time. */
    #[Test]
    public function missingValueMeansNow(): void
    {
        Carbon::setTestNow('2026-09-07 10:00:00');

        $this->assertTrue((new DayOfWeekRule(DayOfWeek::MONDAY))->isValidFor(null));
        $this->assertFalse((new DaysOfWeekRule([DayOfWeek::TUESDAY]))->isValidFor(null));
        $this->assertFalse((new TimeOfDayRule('11:00'))->isValidFor(''));
    }
}

/** An enum with integer values. */
enum NumberForTest: int
{
    case ZERO = 0;
    case ONE = 1;
    case MINUS_FIVE = -5;
}

/** An enum with text values. */
enum TextForTest: string
{
    case ZERO = '0';
    case ONE = '1';
}
