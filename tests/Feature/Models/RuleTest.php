<?php

namespace Tests\Feature\Models;

use Illuminate\Container\Container;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator as LaravelValidator;
use Illuminate\Support\Fluent;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonSerializable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionClass;
use Tests\Feature\TestCase;
use ThreeLeaf\ValidationEngine\Enums\ActiveStatus;
use ThreeLeaf\ValidationEngine\Enums\DayOfWeek;
use ThreeLeaf\ValidationEngine\Models\Rule;
use ThreeLeaf\ValidationEngine\Rules\DaysOfWeekRule;
use ThreeLeaf\ValidationEngine\Rules\DayTimeRule;
use ThreeLeaf\ValidationEngine\Rules\EnumRule;
use ThreeLeaf\ValidationEngine\Rules\OneOfRule;
use ThreeLeaf\ValidationEngine\Rules\ValidationEngineRule;
use ThreeLeaf\ValidationEngine\Services\RuleService;
use Throwable;

/** Test {@link Rule}. */
class RuleTest extends TestCase
{
    use RefreshDatabase;

    /** Test {@link Rule::create()}. */
    #[Test]
    public function ruleCreate()
    {
        $rule = Rule::create([
            'attribute' => 'status',
            'rule_type' => EnumRule::class,
            'parameters' => ['enumClass' => ActiveStatus::class],
        ]);

        $this->assertDatabaseHas('v_rules', [
            'rule_id' => $rule->rule_id,
            'attribute' => 'status',
            'rule_type' => EnumRule::class,
        ]);

        $this->assertEquals('status', $rule->attribute);
        $this->assertEquals(EnumRule::class, $rule->rule_type);
        $this->assertSame(['enumClass' => ActiveStatus::class], $rule->parameters);
    }

    /**
     * Test that a rule can be rehydrated
     *
     * @throws BindingResolutionException
     */
    #[Test]
    public function ruleRehydration()
    {
        /* Create a new Rule with an EnumRule type for ActiveStatus and store it in the database. */
        $rule = Rule::create([
            'attribute' => 'active_status',
            'rule_type' => EnumRule::class,
            'parameters' => [
                'enumClass' => ActiveStatus::class,
                'allowedValues' => [ActiveStatus::ACTIVE],
            ],
        ]);

        // Assume that we have a method to compile validation rules from the database.

        // Use the dynamically retrieved parameters to compile the validation rules.
        $compiledRules = [
            $rule->attribute => [Container::getInstance()->makeWith(EnumRule::class, $rule->parameters)],
        ];

        // Validate with a valid value.
        $data = ['active_status' => ActiveStatus::ACTIVE->value];
        $validator = LaravelValidator::make($data, $compiledRules);

        $this->assertTrue($validator->passes(), 'The validator should pass with a valid enum value.');

        // Validate with an invalid value.
        $invalidData = ['active_status' => 'invalid_status'];
        $validator = LaravelValidator::make($invalidData, $compiledRules);

        $this->assertTrue($validator->fails(), 'The validator should fail with an invalid enum value.');
        $this->assertEquals('The active_status is not a valid instance of ThreeLeaf\ValidationEngine\Enums\ActiveStatus.', $validator->errors()->first('active_status'));
    }

    /** Test {@link Rule::update()}. */
    #[Test]
    public function ruleUpdate()
    {
        $rule = Rule::create([
            'attribute' => 'active_status',
            'rule_type' => EnumRule::class,
            'parameters' => ['enumClass' => ActiveStatus::class],
        ]);

        // Update the rule's parameters.
        $rule->update([
            'parameters' => ['enumClass' => DayOfWeek::class],
        ]);

        $this->assertSame(
            '{"enumClass":"ThreeLeaf\\\\ValidationEngine\\\\Enums\\\\DayOfWeek"}',
            DB::table(Rule::TABLE_NAME)->sole()->parameters,
        );
    }

    /** Test {@link Rule::delete()}. */
    #[Test]
    public function ruleDelete()
    {
        $rule = Rule::create([
            'attribute' => 'active_status',
            'rule_type' => EnumRule::class,
            'parameters' => ['enumClass' => ActiveStatus::class],
        ]);

        $ruleId = $rule->rule_id;
        $rule->delete();

        $this->assertDatabaseMissing('v_rules', [
            'rule_id' => $ruleId,
        ]);
    }

    /** Test {@link Rule::instantiateRule()}. */
    #[Test]
    public function ruleInstantiation()
    {
        $ruleData = [
            'attribute' => 'dayOfWeek',
            'rule_type' => EnumRule::class,
            'parameters' => [
                'enumClass' => DayOfWeek::class,
                'allowedValues' => ['Monday', 'Wednesday', 'Friday'],
            ],
        ];

        $rule = Rule::create($ruleData);

        $validationRule = $rule->instantiateRule();

        $this->assertInstanceOf(EnumRule::class, $validationRule);
        $this->assertSame(DayOfWeek::class, $validationRule->enumClass);
        $this->assertSame([DayOfWeek::MONDAY, DayOfWeek::WEDNESDAY, DayOfWeek::FRIDAY], $validationRule->allowedValues);
    }

    /**
     * Rows that version 2.x stored, and the parameters that they contain.
     *
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function storedParameters(): array
    {
        $parameters = ['enumClass' => DayOfWeek::class, 'allowedValues' => ['Monday']];

        return [
            'encoded once' => [json_encode($parameters), $parameters],
            'encoded twice' => [json_encode(json_encode($parameters)), $parameters],
        ];
    }

    /**
     * Test that a row from version 2.x loads, and that a save gives it the current encoding.
     *
     * @param string               $stored     The content of the column.
     * @param array<string, mixed> $parameters The expected parameters.
     */
    #[Test]
    #[DataProvider('storedParameters')]
    public function rowFromVersion2Loads(string $stored, array $parameters)
    {
        $rule = $this->storeRow($stored);

        $this->assertSame($parameters, $rule->parameters);
        $this->assertSame($parameters, $rule->toArray()['parameters']);
        $this->assertTrue($rule->instantiateRule()->isValidFor('Monday'));
        $this->assertFalse($rule->instantiateRule()->isValidFor('Tuesday'));

        $rule->update(['parameters' => $rule->parameters]);
        $this->assertSame(json_encode($parameters), DB::table(Rule::TABLE_NAME)->sole()->parameters);
    }

    /** Test the two loops of UPGRADE.md: the list of unusable rules, and the change to the new format. */
    #[Test]
    public function upgradeNotesLoops()
    {
        $this->storeRow('"{\\"startTime\\":\\"09:00\\"}"', DayTimeRule::class);
        $broken = $this->storeRow('{"timezone":"Mars/Base"}', DayTimeRule::class);
        $misspelled = $this->storeRow('{"starttime":"09:00"}', DayTimeRule::class);
        $unusable = [];

        Rule::query()->lazyById()->each(function (Rule $rule) use (&$unusable) {
            try {
                $rule->instantiateRule();
            } catch (Throwable) {
                $unusable[] = $rule->rule_id;
            }
        });
        $this->assertEqualsCanonicalizing([$broken->rule_id, $misspelled->rule_id], $unusable);

        $broken->delete();
        $misspelled->delete();
        Rule::query()->lazyById()->each(fn(Rule $rule) => $rule->update(['parameters' => $rule->parameters]));
        $this->assertSame('{"startTime":"09:00"}', DB::table(Rule::TABLE_NAME)->sole()->parameters);
    }

    /** Test that the query of UPGRADE.md finds the time rules whose results change, and no time rule in the correct format. */
    #[Test]
    public function upgradeNotesQueryFindsUnpaddedTimes()
    {
        $notes = file_get_contents(__DIR__ . '/../../../UPGRADE.md');
        $this->assertSame(1, preg_match("/preg_match\\('(.+)', json_encode/", $notes, $match), 'The notes should contain the query.');
        $expected = [
            '{"startTime":"9:00"}' => true,
            '{"startTime":" 9:00 "}' => true,
            '{"startTime":" 09:00"}' => true,
            '{"startTime":"09:00 "}' => true,
            '"{\"endTime\":\"9:00\"}"' => true,
            '{"startTime":"09:00","endTime":"17:00"}' => false,
            '{}' => false,
        ];

        foreach ($expected as $stored => $isFound) {
            $rule = $this->storeRow($stored, DayTimeRule::class);
            $this->assertSame($isFound, preg_match($match[1], json_encode($rule->parameters)) === 1, $stored);
            $rule->instantiateRule();
        }
    }

    /** Test that an empty list from version 2.x, encoded once or twice, means no parameters. */
    #[Test]
    public function emptyListFromVersion2Loads()
    {
        foreach (['[]', '"[]"'] as $stored) {
            $rule = $this->storeRow($stored, DayTimeRule::class);

            $this->assertSame([], $rule->parameters);
            $this->assertStringContainsString('"parameters":{}', $rule->toJson());
            $this->assertTrue($rule->instantiateRule()->isValidFor('2026-09-07 10:00:00'));
        }
    }

    /**
     * Stored JSON without named parameters, and the value that the model shows.
     *
     * @return array<string, array{string, mixed}>
     */
    public static function unusableParameters(): array
    {
        return [
            'text' => ['"{oops"', '{oops'],
            'a list' => ['["Monday"]', ['Monday']],
            'a list encoded twice' => ['"[\\"Monday\\"]"', ['Monday']],
            'a number' => ['5', 5],
            'null' => ['null', null],
        ];
    }

    /**
     * Test that a row without an object is visible, but is not evaluated with the default arguments.
     *
     * @param string $stored The content of the column.
     * @param mixed  $shown  The value that the model shows.
     */
    #[Test]
    #[DataProvider('unusableParameters')]
    public function rowWithoutAnObjectIsNotInstantiated(string $stored, mixed $shown)
    {
        $rule = $this->storeRow($stored, DayTimeRule::class);

        $this->assertSame($shown, $rule->toArray()['parameters']);
        $this->assertNull(app(RuleService::class)->compileRule($rule));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("rule $rule->rule_id does not contain a JSON object");
        $rule->instantiateRule();
    }

    /** Test that a JSON-encoded string, which the 2.x documentation used, is stored as one object. */
    #[Test]
    public function encodedStringIsStoredOnce()
    {
        Rule::create([
            'attribute' => 'day',
            'rule_type' => EnumRule::class,
            'parameters' => json_encode(['enumClass' => 'Example']),
        ]);

        $this->assertSame('{"enumClass":"Example"}', DB::table(Rule::TABLE_NAME)->sole()->parameters);
    }

    /** Test that a whole number with a decimal point keeps its type, because the list rules compare types. */
    #[Test]
    public function decimalNumberKeepsItsType()
    {
        $rule = Rule::create([
            'attribute' => 'rate',
            'rule_type' => OneOfRule::class,
            'parameters' => ['allowedValues' => [1.0]],
        ])->fresh();

        $this->assertTrue($rule->instantiateRule()->isValidFor(1.0));
    }

    /** Test that a rule without parameters stores an empty object. */
    #[Test]
    public function parametersAreOptional()
    {
        $rule = Rule::create(['attribute' => 'day', 'rule_type' => DayTimeRule::class]);
        $this->assertSame([], $rule->parameters);
        $this->assertSame('{}', DB::table(Rule::TABLE_NAME)->sole()->parameters);

        $rule->update(['parameters' => null]);
        $this->assertSame('{}', DB::table(Rule::TABLE_NAME)->sole()->parameters);
    }

    /**
     * Objects with the parameters <code>{"timezone": "UTC"}</code>.
     *
     * @return array<string, array{object}>
     */
    public static function objectsWithNames(): array
    {
        $parameters = ['timezone' => 'UTC'];

        return [
            'decoded JSON' => [(object)$parameters],
            'a collection' => [new Collection($parameters)],
            'an Arrayable' => [new Fluent($parameters)],
            'an Arrayable that is not JsonSerializable' => [new ArrayableParameters($parameters)],
            'a JsonSerializable' => [new JsonSerializableParameters($parameters)],
        ];
    }

    /**
     * Test that the model stores an object with names as version 2.x did.
     *
     * @param object $parameters The object.
     */
    #[Test]
    #[DataProvider('objectsWithNames')]
    public function objectWithNamesIsStored(object $parameters)
    {
        $rule = Rule::create(['attribute' => 'day', 'rule_type' => DayTimeRule::class, 'parameters' => $parameters]);

        $this->assertSame(['timezone' => 'UTC'], $rule->parameters);
        $this->assertSame(['timezone' => 'UTC'], $rule->fresh()->parameters);
        $this->assertTrue($rule->instantiateRule()->isValidFor('2026-09-07 10:00:00'));
        $this->assertSame('{"timezone":"UTC"}', DB::table(Rule::TABLE_NAME)->sole()->parameters);
    }

    /**
     * Test that a copy of a rule from its array form is the same rule.
     *
     * @param array $parameters The parameters.
     */
    #[Test]
    #[TestWith([[]], 'no parameters')]
    #[TestWith([['startTime' => '09:00', 'timezone' => 'UTC']], 'parameters')]
    public function arrayFormCanBeStoredAgain(array $parameters)
    {
        $rule = Rule::create(['attribute' => 'day', 'rule_type' => DayTimeRule::class, 'parameters' => $parameters]);

        $copy = Rule::create($rule->toArray());

        $this->assertNotSame($rule->rule_id, $copy->rule_id);
        $this->assertSame($parameters, $copy->fresh()->parameters);
        $this->assertSame(json_encode((object)$parameters), $copy->fresh()->getRawOriginal('parameters'));
    }

    /** Test that a value which JSON cannot express gets the documented exception. */
    #[Test]
    public function inexpressibleParametersAreRefused()
    {
        foreach ([['timezone' => INF], (object)['timezone' => "\xFF"]] as $parameters) {
            try {
                new Rule(['parameters' => $parameters]);
                $this->fail('The parameters should be refused.');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('JSON cannot express', $exception->getMessage());
            }
        }
    }

    /** Test that a whole number with a decimal point keeps its type inside an object. */
    #[Test]
    public function decimalNumberInAnObjectKeepsItsType()
    {
        $rule = new Rule(['parameters' => (object)['allowedValues' => [1.0]]]);

        $this->assertSame(['allowedValues' => [1.0]], $rule->parameters);
    }

    /**
     * Stored rules with a parameter name that the rule class does not have.
     *
     * @return array<string, array{class-string, string, string}>
     */
    public static function misspelledParameters(): array
    {
        return [
            'every argument has a default' => [DaysOfWeekRule::class, '{"dayOfWeek":["Monday"]}', 'dayOfWeek'],
            'other letter case' => [DayTimeRule::class, '{"starttime":"09:00"}', 'starttime'],
            'beside correct names' => [DayTimeRule::class, '{"startTime":"09:00","end":"17:00","zone":"UTC"}', 'end, zone'],
            'encoded twice' => [DayTimeRule::class, '"{\\"starttime\\":\\"09:00\\"}"', 'starttime'],
        ];
    }

    /**
     * Test that a rule with a misspelled parameter name is not evaluated with the default value.
     *
     * @param class-string $ruleType The rule class.
     * @param string       $stored   The content of the column.
     * @param string       $names    The names in the message.
     */
    #[Test]
    #[DataProvider('misspelledParameters')]
    public function misspelledParameterIsRefusedAndNamed(string $ruleType, string $stored, string $names)
    {
        $rule = $this->storeRow($stored, $ruleType);

        $this->assertNull(app(RuleService::class)->compileRule($rule));
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("rule $rule->rule_id has unknown names: $names.");
        $rule->instantiateRule();
    }

    /**
     * Values that are not named parameters.
     *
     * @return array<string, array{mixed}>
     */
    public static function invalidParameters(): array
    {
        return [
            'a list' => [['Monday']],
            'text' => ['{oops'],
            'an encoded list' => ['["Monday"]'],
            'a number' => [5],
            'a collection that is a list' => [new Collection(['Monday'])],
            'an object that is a number in JSON' => [new JsonSerializableParameters(5)],
            'an enum case' => [DayOfWeek::MONDAY],
            'an object of another class' => [new ReflectionClass(Rule::class)],
        ];
    }

    /**
     * Test that a value without parameter names is refused.
     *
     * @param mixed $parameters The value.
     */
    #[Test]
    #[DataProvider('invalidParameters')]
    public function invalidParametersAreRefused(mixed $parameters)
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The parameters must be a JSON object');

        new Rule(['parameters' => $parameters]);
    }

    /** Test that a rule loaded without its parameters is not evaluated with the default arguments. */
    #[Test]
    public function partlyLoadedRuleIsNotInstantiated()
    {
        $this->storeRow('{"startTime":"23:00"}', DayTimeRule::class);
        $rule = Rule::select('rule_id', 'attribute', 'rule_type')->sole();

        $this->expectException(InvalidArgumentException::class);
        $rule->instantiateRule();
    }

    /** Test {@link Rule::instantiateRule()} with a row that names the abstract base class. */
    #[Test]
    public function abstractRuleIsNotInstantiated()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must be a concrete class');

        $this->storeRow('{}', ValidationEngineRule::class)->instantiateRule();
    }

    /** Test that the factory makes a rule that can be evaluated. */
    #[Test]
    public function factoryMakesAValidRule()
    {
        $this->assertTrue(Rule::factory()->create()->instantiateRule()->isValidFor('Active'));
    }

    /**
     * Insert a row without the model, so that the casts do not change it.
     *
     * @param string $parameters The content of the column.
     * @param string $ruleType   The rule class.
     *
     * @return Rule The rule as the model loads it.
     */
    private function storeRow(string $parameters, string $ruleType = EnumRule::class): Rule
    {
        $ruleId = Str::uuid()->toString();
        DB::table(Rule::TABLE_NAME)->insert([
            'rule_id' => $ruleId,
            'attribute' => 'day',
            'rule_type' => $ruleType,
            'parameters' => $parameters,
        ]);

        return Rule::find($ruleId);
    }
}

/** Parameters that convert to an array only. */
class ArrayableParameters implements Arrayable
{
    public function __construct(private readonly array $parameters)
    {
    }

    /** {@inheritDoc} */
    public function toArray(): array
    {
        return $this->parameters;
    }
}

/** Parameters that convert to JSON only. */
class JsonSerializableParameters implements JsonSerializable
{
    public function __construct(private readonly mixed $parameters)
    {
    }

    /** {@inheritDoc} */
    public function jsonSerialize(): mixed
    {
        return $this->parameters;
    }
}
