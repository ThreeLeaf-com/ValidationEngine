<?php

namespace Tests\Feature\Http\Controllers\Api;

use Closure;
use Error;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use stdClass;
use Tests\Feature\TestCase;
use ThreeLeaf\ValidationEngine\Enums\ActiveStatus;
use ThreeLeaf\ValidationEngine\Http\Requests\RuleRequest;
use ThreeLeaf\ValidationEngine\Models\Rule;
use ThreeLeaf\ValidationEngine\Models\Validator;
use ThreeLeaf\ValidationEngine\Models\ValidatorRule;
use ThreeLeaf\ValidationEngine\Rules\DayOfWeekRule;
use ThreeLeaf\ValidationEngine\Rules\DaysOfWeekRule;
use ThreeLeaf\ValidationEngine\Rules\DayTimeRule;
use ThreeLeaf\ValidationEngine\Rules\EnumRule;
use ThreeLeaf\ValidationEngine\Rules\NoneOfRule;
use ThreeLeaf\ValidationEngine\Rules\OneOfRule;
use ThreeLeaf\ValidationEngine\Rules\TimeOfDayRule;
use ThreeLeaf\ValidationEngine\Rules\TimesOfDayRule;
use ThreeLeaf\ValidationEngine\Rules\ValidationEngineRule;

/** Test the input contract of the rules API: {@link RuleRequest}. */
class RuleInputTest extends TestCase
{
    use RefreshDatabase;

    /** A body that the API accepts. */
    private const VALID = [
        'attribute' => 'status',
        'rule_type' => EnumRule::class,
        'parameters' => ['enumClass' => ActiveStatus::class, 'allowedValues' => ['Active']],
    ];

    /**
     * Bodies that the API refuses, as changes to {@link self::VALID}, and the field that the error names.
     *
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function refusedBodies(): array
    {
        $enum = ['enumClass' => ActiveStatus::class];

        return [
            'attribute is too long' => [['attribute' => str_repeat('a', 256)], 'attribute'],
            'attribute contains a NUL character' => [['attribute' => "a\0b"], 'attribute'],
            'rule_type is not a class' => [['rule_type' => 'nope'], 'rule_type'],
            'rule_type is a class that is not a rule' => [['rule_type' => stdClass::class], 'rule_type'],
            'rule_type is a model' => [['rule_type' => Rule::class], 'rule_type'],
            'rule_type is the abstract base class' => [['rule_type' => ValidationEngineRule::class], 'rule_type'],
            'rule_type is an abstract rule' => [['rule_type' => AbstractTestRule::class], 'rule_type'],
            'rule_type is a list' => [['rule_type' => [EnumRule::class]], 'rule_type'],
            'rule_type is a number' => [['rule_type' => 1], 'rule_type'],
            'rule_type is null' => [['rule_type' => null], 'rule_type'],
            'parameters is a JSON-encoded string' => [['parameters' => json_encode($enum)], 'parameters'],
            'parameters is a string that is not JSON' => [['parameters' => '{oops'], 'parameters'],
            'parameters is a number' => [['parameters' => 5], 'parameters'],
            'parameters is false' => [['parameters' => false], 'parameters'],
            'parameters is a list' => [['parameters' => ['Active']], 'parameters'],
            'parameters is a list for a rule that needs none' => [
                ['rule_type' => DayTimeRule::class, 'parameters' => ['Monday']],
                'parameters',
            ],
            'a parameter name is misspelled' => [
                ['rule_type' => DayTimeRule::class, 'parameters' => ['dayofweek' => 'Monday']],
                'parameters',
            ],
            'rule_type is a class that PHP cannot load' => [
                ['rule_type' => 'Illuminate\\Broadcasting\\Mercure\\CachingTokenProvider'],
                'rule_type',
            ],
            'a required parameter is absent' => [['parameters' => ['allowedValues' => ['Active']]], 'parameters'],
            'parameters is null for a rule that needs one' => [['parameters' => null], 'parameters'],
            'a parameter has the wrong type' => [['parameters' => ['enumClass' => ['a']]], 'parameters'],
            'an allowed value is a list' => [['parameters' => $enum + ['allowedValues' => [['a']]]], 'parameters'],
            'the enum does not exist' => [['parameters' => ['enumClass' => 'App\\Nope']], 'parameters'],
            'an allowed value is not a case' => [['parameters' => $enum + ['allowedValues' => ['Nope']]], 'parameters'],
            'the day does not exist' => [
                ['rule_type' => DayOfWeekRule::class, 'parameters' => ['dayOfWeek' => 'Someday']],
                'parameters',
            ],
            'one of the days does not exist' => [
                ['rule_type' => DaysOfWeekRule::class, 'parameters' => ['daysOfWeek' => ['Monday', 'Someday']]],
                'parameters',
            ],
            'one of the days is a number' => [
                ['rule_type' => DaysOfWeekRule::class, 'parameters' => ['daysOfWeek' => [1]]],
                'parameters',
            ],
            'the timezone of a day does not exist' => [
                ['rule_type' => DayOfWeekRule::class, 'parameters' => ['dayOfWeek' => 'All', 'timezone' => 'Mars/Base']],
                'parameters',
            ],
            'the timezone of several days does not exist' => [
                ['rule_type' => DaysOfWeekRule::class, 'parameters' => ['timezone' => 'Mars/Base']],
                'parameters',
            ],
            'the timezone of a time does not exist' => [
                ['rule_type' => TimeOfDayRule::class, 'parameters' => ['timezone' => 'Mars/Base']],
                'parameters',
            ],
            'a time range is incomplete' => [
                ['rule_type' => TimesOfDayRule::class, 'parameters' => ['timeRanges' => [['startTime' => '09:00']]]],
                'parameters',
            ],
        ];
    }

    /**
     * Test that POST answers 422, names the field and stores nothing.
     *
     * @param array<string, mixed> $changes The changes to the valid body.
     * @param string               $field   The field that the error names.
     */
    #[Test]
    #[DataProvider('refusedBodies')]
    public function storeRefuses(array $changes, string $field)
    {
        $response = $this->postJson('/api/rules', array_merge(self::VALID, $changes));

        $response->assertStatus(422)->assertOnlyJsonValidationErrors($field);
        $this->assertDatabaseCount(Rule::TABLE_NAME, 0);
    }

    /**
     * Test that PUT and PATCH answer 422, name the field and change nothing.
     *
     * @param array<string, mixed> $changes The changes to the valid body.
     * @param string               $field   The field that the error names.
     */
    #[Test]
    #[DataProvider('refusedBodies')]
    public function updateRefuses(array $changes, string $field)
    {
        $rule = Rule::create(self::VALID);
        $before = DB::table(Rule::TABLE_NAME)->first();

        foreach (['PUT', 'PATCH'] as $method) {
            $response = $this->json($method, "/api/rules/$rule->rule_id", array_merge(self::VALID, $changes));

            $response->assertStatus(422)->assertOnlyJsonValidationErrors($field);
            $this->assertEquals($before, DB::table(Rule::TABLE_NAME)->first());
        }
    }

    /**
     * A rule of each type as an API client sends it, a value that passes and a value that fails.
     *
     * @return array<string, array{class-string, array<string, mixed>, mixed, mixed}>
     */
    public static function everyRuleType(): array
    {
        /* 7 September 2026 is a Monday. */
        $range = ['startTime' => '09:00', 'endTime' => '17:00', 'timezone' => 'UTC'];

        return [
            'EnumRule' => [
                EnumRule::class,
                ['enumClass' => ActiveStatus::class, 'allowedValues' => ['Active']],
                'Active',
                'Inactive',
            ],
            'OneOfRule' => [OneOfRule::class, ['allowedValues' => ['US', '/^C/', 7, ['nested']]], 'CA', 'FR'],
            'NoneOfRule' => [NoneOfRule::class, ['disallowedValues' => ['bogus']], 'fine', 'bogus'],
            'DayOfWeekRule' => [
                DayOfWeekRule::class,
                ['dayOfWeek' => 'Monday'],
                '2026-09-07 10:00:00',
                '2026-09-08 10:00:00',
            ],
            'DaysOfWeekRule' => [
                DaysOfWeekRule::class,
                ['daysOfWeek' => ['Monday', 'Weekend'], 'timezone' => 'UTC'],
                '2026-09-06 10:00:00',
                '2026-09-08 10:00:00',
            ],
            'TimeOfDayRule' => [TimeOfDayRule::class, $range, '2026-09-07 10:00:00', '2026-09-07 18:00:00'],
            'TimesOfDayRule' => [
                TimesOfDayRule::class,
                ['timeRanges' => [$range]],
                '2026-09-07 10:00:00',
                '2026-09-07 18:00:00',
            ],
            'DayTimeRule' => [
                DayTimeRule::class,
                ['dayOfWeek' => 'Monday'] + $range,
                '2026-09-07 10:00:00',
                '2026-09-08 10:00:00',
            ],
        ];
    }

    /**
     * Test that a rule created through the API reads back as sent, and that a validator evaluates it.
     *
     * @param string               $ruleType   The rule class.
     * @param array<string, mixed> $parameters The parameters that the client sends.
     * @param mixed                $passes     A value that the rule accepts.
     * @param mixed                $fails      A value that the rule refuses.
     */
    #[Test]
    #[DataProvider('everyRuleType')]
    public function createdRuleIsEvaluated(string $ruleType, array $parameters, mixed $passes, mixed $fails)
    {
        $body = ['attribute' => 'subject', 'rule_type' => $ruleType, 'parameters' => $parameters];

        $created = $this->postJson('/api/rules', $body)->assertCreated()->assertJson($body);
        $ruleId = $created->json('rule_id');
        $this->attachToValidator($ruleId);

        $shown = $this->getJson("/api/rules/$ruleId")->assertOk();
        $this->assertSame($parameters, $shown->json('parameters'));
        $this->assertInstanceOf(stdClass::class, $this->rawParameters($shown));
        $this->assertSame($parameters, json_decode($this->storedParameters(), true));

        $this->validate($passes)->assertOk()->assertExactJson(['success' => true]);
        $this->validate($fails)->assertStatus(422)->assertExactJson(['success' => false]);
    }

    /**
     * Bodies without parameters, as JSON text, because a PHP array cannot express <code>{}</code>.
     *
     * @return array<string, array{string}>
     */
    public static function emptyParameters(): array
    {
        return [
            'missing' => [''],
            'null' => [', "parameters": null'],
            'an empty object' => [', "parameters": {}'],
            'an empty list, which is how PHP encodes an empty array' => [', "parameters": []'],
        ];
    }

    /**
     * Test that missing, null and empty parameters all mean an empty object on POST and PUT.
     *
     * @param string $parameters The part of the body with the parameters.
     */
    #[Test]
    #[DataProvider('emptyParameters')]
    public function emptyParametersMeanAnEmptyObject(string $parameters)
    {
        $body = '{"attribute": "subject", "rule_type": ' . json_encode(DayTimeRule::class) . $parameters . '}';
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];

        $created = $this->call('POST', '/api/rules', [], [], [], $headers, $body)->assertCreated();
        $this->assertEquals(new stdClass(), $this->rawParameters($created));
        $this->assertSame('{}', $this->storedParameters());

        $ruleId = $created->json('rule_id');
        $this->attachToValidator($ruleId);
        $this->validate('2026-09-07 10:00:00')->assertOk();

        Rule::find($ruleId)->update(['parameters' => ['startTime' => '09:00']]);
        $updated = $this->call('PUT', "/api/rules/$ruleId", [], [], [], $headers, $body)->assertOk();
        $this->assertEquals(new stdClass(), $this->rawParameters($updated));
        $this->assertSame('{}', $this->storedParameters());

        $this->assertEquals([new stdClass()], array_column(json_decode($this->getJson('/api/rules')->content()), 'parameters'));
    }

    /** Text that the input middleware of Laravel changes, inside the parameters. */
    private const TEXT = ['disallowedValues' => ['', ' ', ' padded ', "line\n", 'N/A', null, ['nested' => ' x ']]];

    /** Test that the text in the parameters is stored as sent, on POST, PUT and PATCH. */
    #[Test]
    public function textInParametersIsStoredUnchanged()
    {
        $body = ['attribute' => ' subject ', 'rule_type' => NoneOfRule::class, 'parameters' => self::TEXT];

        $created = $this->postJson('/api/rules', $body)->assertCreated();
        $this->assertSame('subject', $created->json('attribute'), 'The middleware should be active in this test.');
        $this->assertSame(self::TEXT, $created->json('parameters'));
        $this->assertSame(self::TEXT, json_decode($this->storedParameters(), true));

        foreach (['PUT', 'PATCH'] as $method) {
            $rule = Rule::sole();
            $rule->update(['parameters' => ['disallowedValues' => ['other']]]);

            $updated = $this->json($method, "/api/rules/$rule->rule_id", $body)->assertOk();
            $this->assertSame(self::TEXT, $updated->json('parameters'));
            $this->assertSame(self::TEXT, json_decode($this->storedParameters(), true));
        }

        $rule = Rule::sole()->instantiateRule();
        $this->assertFalse($rule->isValidFor(''));
        $this->assertFalse($rule->isValidFor(' padded '));
        $this->assertTrue($rule->isValidFor('padded'));
    }

    /** Test that the API judges the data of a JSON body as sent, by the same comparison as a call in PHP. */
    #[Test]
    public function dataIsJudgedAsSent()
    {
        $entries = ['', ' padded '];
        $rule = Rule::create(['attribute' => 'subject', 'rule_type' => NoneOfRule::class, 'parameters' => ['disallowedValues' => $entries]]);
        $this->attachToValidator($rule->rule_id);

        $this->validate('')->assertStatus(422);
        $this->validate(' padded ')->assertStatus(422);
        $this->validate('padded')->assertOk();
        $this->validate(null)->assertOk();

        $rule->update(['rule_type' => OneOfRule::class, 'parameters' => ['allowedValues' => $entries]]);
        $this->validate('')->assertOk();
        $this->validate(' padded ')->assertOk();
        $this->validate('padded')->assertStatus(422);
        $this->validate(null)->assertStatus(422);
    }

    /** Test the upgrade advice for a fixed text in a deny list: padded text is another text, and a pattern finds it. */
    #[Test]
    public function paddedTextIsNotTheRefusedText()
    {
        $rule = Rule::create(['attribute' => 'subject', 'rule_type' => NoneOfRule::class, 'parameters' => ['disallowedValues' => ['admin']]]);
        $this->attachToValidator($rule->rule_id);
        $padded = [' admin ', "admin\n", "\u{200B}admin"];

        $this->validate('admin')->assertStatus(422);
        array_walk($padded, fn(string $value) => $this->validate($value)->assertOk());

        $rule->update(['parameters' => ['disallowedValues' => ['/^admin$/']]]);
        $this->validate(' admin ')->assertOk();

        $rule->update(['parameters' => ['disallowedValues' => ['/admin/']]]);
        array_walk($padded, fn(string $value) => $this->validate($value)->assertStatus(422));

        $rule->update(['rule_type' => OneOfRule::class, 'parameters' => ['allowedValues' => ['admin']]]);
        $this->validate('admin')->assertOk();
        array_walk($padded, fn(string $value) => $this->validate($value)->assertStatus(422));
    }

    /** Test the upgrade advice for a refused empty value, and for a fixed text with special characters. */
    #[Test]
    public function patternsOfTheUpgradeNotesRefuseTheText()
    {
        $rule = Rule::create(['attribute' => 'subject', 'rule_type' => NoneOfRule::class, 'parameters' => ['disallowedValues' => [null]]]);
        $this->attachToValidator($rule->rule_id);
        $this->validate(null)->assertStatus(422);
        $this->validate('')->assertOk();

        $rule->update(['parameters' => ['disallowedValues' => ['/^[\s\p{Z}\p{C}]*$/u']]]);
        foreach ([null, '', ' ', "\n", "\0", "\u{A0}", "\u{200B}", "\u{3000}", "\u{FEFF}"] as $value) {
            $this->validate($value)->assertStatus(422);
        }
        $this->validate('x')->assertOk();

        $rule->update(['parameters' => ['disallowedValues' => ['/N/A/']]]);
        $this->validate('N/A')->assertOk();

        $pattern = '/' . preg_quote('N/A', '/') . '/';
        $this->assertSame('/N\/A/', $pattern);
        $rule->update(['parameters' => ['disallowedValues' => [$pattern]]]);
        $this->validate(' N/A ')->assertStatus(422);

        /* The JSON text of the notes, with each backslash written twice, contains the same pattern. */
        $this->assertSame($pattern, json_decode('"/N\\\\/A/"'));
    }

    /** Test that form fields and the query string of a JSON request are judged after the middleware trimmed them. */
    #[Test]
    public function formFieldsAndTheQueryAreStillTrimmed()
    {
        $rule = Rule::create(['attribute' => 'subject', 'rule_type' => NoneOfRule::class, 'parameters' => ['disallowedValues' => ['admin']]]);
        $this->attachToValidator($rule->rule_id);

        $this->post('/api/validators/validate', ['validator_id' => 'subject-validator', 'subject' => ' admin '])->assertStatus(422);
        $this->postJson('/api/validators/validate?subject=%20admin%20', ['validator_id' => 'subject-validator'])->assertStatus(422);
    }

    /** Test that a client cannot replace a value that middleware of the application set, changed or removed. */
    #[Test]
    public function middlewareOfTheApplicationHasTheLastWord()
    {
        Route::pushMiddlewareToGroup('api', ChangeInputForTest::class);
        foreach (['role' => 'guest', 'removed' => null, 'subject' => ' as sent '] as $attribute => $expected) {
            Validator::query()->delete();
            $rule = Rule::create(['attribute' => $attribute, 'rule_type' => OneOfRule::class, 'parameters' => ['allowedValues' => [$expected]]]);
            $this->attachToValidator($rule->rule_id);

            $this->postJson('/api/validators/validate', [
                'validator_id' => 'subject-validator',
                'role' => 'admin',
                'removed' => 'from the client',
                'subject' => ' as sent ',
            ])->assertOk();
        }
    }

    /**
     * Test that an uploaded file cannot become a part of the parameters.
     *
     * @param array $path The place of the file in the parameters.
     */
    #[Test]
    #[TestWith([['evil']], 'unknown name')]
    #[TestWith([['disallowedValues', 1]], 'entry of a list')]
    public function fileInParametersIsRefused(array $path)
    {
        $body = ['attribute' => 'a', 'rule_type' => NoneOfRule::class, 'parameters' => ['disallowedValues' => ['x']]];
        data_set($body, ['parameters', ...$path], UploadedFile::fake()->create('a.txt', 1));

        $this->post('/api/rules', $body, ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertOnlyJsonValidationErrors(['parameters' => 'must not contain a file']);
        $this->assertDatabaseCount(Rule::TABLE_NAME, 0);
    }

    /** Test that empty text in place of the object is refused, also with the middleware that makes it null. */
    #[Test]
    public function emptyTextIsNotAnObject()
    {
        foreach (['', ' '] as $parameters) {
            $this->postJson('/api/rules', ['attribute' => 'a', 'rule_type' => DayTimeRule::class, 'parameters' => $parameters])
                ->assertStatus(422)
                ->assertOnlyJsonValidationErrors('parameters');
        }
        $this->assertDatabaseCount(Rule::TABLE_NAME, 0);
    }

    /** Test that a request with form fields still works. The middleware has already changed its text. */
    #[Test]
    public function formFieldsAreAccepted()
    {
        $this->post('/api/rules', [
            'attribute' => 'a',
            'rule_type' => NoneOfRule::class,
            'parameters' => ['disallowedValues' => [' x ']],
        ])->assertCreated();

        $this->assertSame('{"disallowedValues":["x"]}', $this->storedParameters());
    }

    /**
     * Raw bodies with content that JSON cannot store.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function inexpressibleBodies(): array
    {
        $enum = 'attribute=a&rule_type=' . urlencode(DayTimeRule::class);

        return [
            'an infinite number' => [
                'application/json',
                '{"attribute": "a", "rule_type": ' . json_encode(OneOfRule::class) . ', "parameters": {"allowedValues": [1e999]}}',
                'parameters',
            ],
            'a parameter that is not UTF-8' => [
                'application/x-www-form-urlencoded',
                "$enum&parameters[timezone]=%FF",
                'parameters',
            ],
            'an attribute that is not UTF-8' => [
                'application/x-www-form-urlencoded',
                str_replace('attribute=a', 'attribute=%FF', $enum),
                'attribute',
            ],
        ];
    }

    /**
     * Test that content that JSON cannot store gets 422, not an encoding error.
     *
     * @param string $type  The content type.
     * @param string $body  The raw body.
     * @param string $field The field that the error names.
     */
    #[Test]
    #[DataProvider('inexpressibleBodies')]
    public function inexpressibleContentIsRefused(string $type, string $body, string $field)
    {
        $form = [];
        if ($type !== 'application/json') {
            parse_str($body, $form);
        }
        $headers = ['CONTENT_TYPE' => $type, 'HTTP_ACCEPT' => 'application/json'];
        $rule = Rule::create(self::VALID);

        foreach (['POST' => '/api/rules', 'PUT' => "/api/rules/$rule->rule_id"] as $method => $path) {
            $this->call($method, $path, $form, [], [], $headers, $body)
                ->assertStatus(422)
                ->assertOnlyJsonValidationErrors($field);
        }
        $this->assertDatabaseCount(Rule::TABLE_NAME, 1);
    }

    /** Test that the API shows the text of a 2.x row that is not JSON, and does not evaluate the row. */
    #[Test]
    public function unreadableRowIsShownAndNotEvaluated()
    {
        $rule = Rule::create(['attribute' => 'subject', 'rule_type' => DayTimeRule::class]);
        DB::table(Rule::TABLE_NAME)->update(['parameters' => '"{oops"']);
        $this->attachToValidator($rule->rule_id);

        $this->getJson("/api/rules/$rule->rule_id")->assertOk()->assertJsonPath('parameters', '{oops');
        $this->getJson('/api/rules')->assertOk()->assertJsonPath('0.parameters', '{oops');
        $this->validate('2026-09-07 10:00:00')->assertStatus(500);
    }

    /** Test that the API stores the class name as PHP declares it, whatever spelling the client uses. */
    #[Test]
    public function ruleTypeIsStoredInItsCanonicalForm()
    {
        $body = array_merge(self::VALID, ['rule_type' => '\\' . strtoupper(EnumRule::class)]);
        class_exists(EnumRule::class);

        $this->postJson('/api/rules', $body)->assertCreated()->assertJsonPath('rule_type', EnumRule::class);
        $this->assertDatabaseHas(Rule::TABLE_NAME, ['rule_type' => EnumRule::class]);
    }

    /** Test that an application can use its own rule class. */
    #[Test]
    public function ruleTypeCanBeARuleOfTheApplication()
    {
        $body = ['attribute' => 'subject', 'rule_type' => ConcreteTestRule::class];

        $this->attachToValidator($this->postJson('/api/rules', $body)->assertCreated()->json('rule_id'));

        $this->validate('yes')->assertOk();
        $this->validate('no')->assertStatus(422);
    }

    /** Test that a list or an object is not a case of an enum. */
    #[Test]
    public function listIsNotAnEnumCase()
    {
        $this->attachToValidator(Rule::create(array_merge(self::VALID, ['attribute' => 'subject']))->rule_id);

        $this->validate(['Active'])->assertStatus(422)->assertExactJson(['success' => false]);
        $this->validate(['a' => 'Active'])->assertStatus(422)->assertExactJson(['success' => false]);
    }

    /** Test that an unexpected error of a rule gives the documented 500 body. */
    #[Test]
    public function errorDuringEvaluationGivesTheDocumentedBody()
    {
        $this->attachToValidator(Rule::create(['attribute' => 'subject', 'rule_type' => ConcreteTestRule::class])->rule_id);

        $this->validate('raise an error')
            ->assertStatus(500)
            ->assertExactJson(['success' => false, 'error' => 'Internal Server Error']);
    }

    /**
     * Get the parameters of a response without the conversion of JSON objects to PHP arrays.
     *
     * @param TestResponse $response The response with one rule.
     *
     * @return mixed The parameters.
     */
    private function rawParameters(TestResponse $response): mixed
    {
        return json_decode($response->content())->parameters;
    }

    /**
     * Get the parameters column of the only rule, as the database stores it.
     *
     * @return string The JSON text.
     */
    private function storedParameters(): string
    {
        return DB::table(Rule::TABLE_NAME)->sole()->parameters;
    }

    /**
     * Create an active validator with one rule.
     *
     * @param string $ruleId The rule.
     */
    private function attachToValidator(string $ruleId): void
    {
        $validator = Validator::create(['name' => 'subject-validator', 'active_status' => ActiveStatus::ACTIVE]);
        ValidatorRule::create([
            'validator_id' => $validator->validator_id,
            'rule_id' => $ruleId,
            'order_number' => 1,
            'active_status' => ActiveStatus::ACTIVE,
        ]);
    }

    /**
     * Evaluate a value through the API.
     *
     * @param mixed $value The value.
     *
     * @return TestResponse The response.
     */
    private function validate(mixed $value): TestResponse
    {
        return $this->postJson('/api/validators/validate', ['validator_id' => 'subject-validator', 'subject' => $value]);
    }
}

/** Middleware of an application that decides about two fields. */
class ChangeInputForTest
{
    /** Set one field and remove another. */
    public function handle(Request $request, Closure $next): mixed
    {
        $request->merge(['role' => 'guest']);
        $request->offsetUnset('removed');

        return $next($request);
    }
}

/** A rule class that cannot be instantiated. */
abstract class AbstractTestRule extends ValidationEngineRule
{
}

/** A rule class of an application, without a constructor. */
class ConcreteTestRule extends AbstractTestRule
{
    /** {@inheritDoc} */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === 'raise an error') {
            throw new Error('An error of the rule.');
        }
        if ($value !== 'yes') {
            $fail("The $attribute must be yes.");
        }
    }
}
