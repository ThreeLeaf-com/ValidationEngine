<?php

namespace Tests\Feature\Services;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\TestCase;
use ThreeLeaf\ValidationEngine\Enums\ActiveStatus;
use ThreeLeaf\ValidationEngine\Models\Rule;
use ThreeLeaf\ValidationEngine\Models\Validator;
use ThreeLeaf\ValidationEngine\Models\ValidatorRule;
use ThreeLeaf\ValidationEngine\Rules\DayTimeRule;
use ThreeLeaf\ValidationEngine\Services\RuleService;
use ThreeLeaf\ValidationEngine\Services\ValidatorService;

/** Test {@link ValidatorService}. */
class ValidatorServiceTest extends TestCase
{
    use RefreshDatabase;

    protected ValidatorService $validatorService;

    /** Test {@link ValidatorService::runValidator()} with valid validator and valid rules. */
    #[Test]
    public function runValidatorWithValidData()
    {
        $validator = Validator::create([
            'validator_id' => 'valid-uuid',
            'name' => 'ValidValidator',
            'active_status' => ActiveStatus::ACTIVE,
        ]);

        $rule = Rule::create([
            'rule_id' => 'rule-uuid',
            'attribute' => 'name',
            'rule_type' => DayTimeRule::class,
            'parameters' => [],
        ]);

        ValidatorRule::create([
            'validator_id' => $validator->validator_id,
            'rule_id' => $rule->rule_id,
            'order_number' => 1,
            'active_status' => ActiveStatus::ACTIVE,
        ]);

        // Mock the RuleService to return true for valid rules
        $ruleServiceMock = Mockery::mock(RuleService::class);
        $ruleServiceMock->shouldReceive('validateRules')
            ->once()
            ->andReturn(true);

        $this->app->instance(RuleService::class, $ruleServiceMock);

        $this->validatorService = $this->app->make(ValidatorService::class);

        $isValid = $this->validatorService->runValidatorById($validator->validator_id, ['name' => 'valid']);
        $this->assertTrue($isValid, 'The data should be valid for the given validator and rule set.');
    }

    /** Test {@link ValidatorService::runValidator()} with invalid data. */
    #[Test]
    public function runValidatorWithInvalidData()
    {
        $validator = Validator::create([
            'validator_id' => 'invalid-uuid',
            'name' => 'InvalidValidator',
            'active_status' => ActiveStatus::ACTIVE,
        ]);

        $rule = Rule::create([
            'rule_id' => 'rule-uuid',
            'attribute' => 'name',
            'rule_type' => DayTimeRule::class,
            'parameters' => [],
        ]);

        ValidatorRule::create([
            'validator_id' => $validator->validator_id,
            'rule_id' => $rule->rule_id,
            'order_number' => 1,
            'active_status' => ActiveStatus::ACTIVE,
        ]);

        // Mock the RuleService to return false for invalid rules
        $ruleServiceMock = Mockery::mock(RuleService::class);
        $ruleServiceMock->shouldReceive('validateRules')
            ->once()
            ->with(Mockery::type('array'), ['name' => null])
            ->andReturn(false);

        $this->app->instance(RuleService::class, $ruleServiceMock);

        $this->validatorService = $this->app->make(ValidatorService::class);

        $isValid = $this->validatorService->runValidatorById($validator->validator_id, ['name' => null]);
        $this->assertFalse($isValid, 'The data should be invalid for the given validator and rule set.');
    }

    /** Test {@link ValidatorService::runValidator()} with non-existent validator. */
    #[Test]
    public function runValidatorWithNonExistentValidator()
    {
        $ruleServiceMock = Mockery::mock(RuleService::class);
        $ruleServiceMock->shouldNotReceive('validateRules');

        $this->app->instance(RuleService::class, $ruleServiceMock);

        $this->validatorService = $this->app->make(ValidatorService::class);

        // Non-existent validator ID
        $isValid = $this->validatorService->runValidatorById('non-existent-uuid', ['name' => 'value']);
        $this->assertFalse($isValid, 'The validation should fail with a non-existent validator.');
    }

    /** Test that an inactive validator accepts nothing, by ID and by name, although its active rule accepts the data. */
    #[Test]
    public function inactiveValidatorAcceptsNothing()
    {
        $validator = $this->validatorThatAccepts('InactiveValidator');
        $data = ['time' => '2026-09-07 10:00:00'];
        $this->assertTrue($this->validatorService->runValidatorById($validator->validator_id, $data));
        $this->assertTrue($this->validatorService->runValidatorById('InactiveValidator', $data));

        $validator->update(['active_status' => ActiveStatus::INACTIVE]);

        $this->assertFalse($this->validatorService->runValidatorById($validator->validator_id, $data));
        $this->assertFalse($this->validatorService->runValidatorById('InactiveValidator', $data));
    }

    /** Test that a name does not reach the ID column, which some databases compare with UUIDs only. */
    #[Test]
    public function nameIsNotComparedWithTheId()
    {
        $this->validatorThatAccepts('StateValidator');
        DB::enableQueryLog();

        $this->validatorService->runValidatorById('StateValidator', []);

        $this->assertStringNotContainsString('validator_id', DB::getQueryLog()[0]['query']);
        $this->assertSame(['Active', 'StateValidator'], array_slice(DB::getQueryLog()[0]['bindings'], 0, 2));
    }

    /** Test that an ID wins over another validator that has this ID as its name. */
    #[Test]
    public function idWinsOverAName()
    {
        $validator = $this->validatorThatAccepts('Original');
        Validator::create(['name' => $validator->validator_id]);

        $this->assertTrue($this->validatorService->runValidatorById($validator->validator_id, []));
    }

    /** Test that a name in the form of a UUID is found. */
    #[Test]
    public function uuidCanBeAName()
    {
        $name = Str::uuid()->toString();
        $this->validatorThatAccepts($name);

        $this->assertTrue($this->validatorService->runValidatorById($name, []));
    }

    /**
     * Create an active validator with one active rule that accepts every date.
     *
     * @param string $name The name.
     *
     * @return Validator The validator.
     */
    private function validatorThatAccepts(string $name): Validator
    {
        $validator = Validator::create(['name' => $name, 'active_status' => ActiveStatus::ACTIVE]);
        $rule = Rule::create(['attribute' => 'time', 'rule_type' => DayTimeRule::class]);
        ValidatorRule::create([
            'validator_id' => $validator->validator_id,
            'rule_id' => $rule->rule_id,
            'active_status' => ActiveStatus::ACTIVE,
        ]);

        return $validator;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->validatorService = app(ValidatorService::class);
    }
}
