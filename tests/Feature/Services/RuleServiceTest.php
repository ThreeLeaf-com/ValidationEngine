<?php

namespace Tests\Feature\Services;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator as LaravelValidator;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\TestCase;
use ThreeLeaf\ValidationEngine\Enums\DayOfWeek;
use ThreeLeaf\ValidationEngine\Models\Rule;
use ThreeLeaf\ValidationEngine\Rules\DayOfWeekRule;
use ThreeLeaf\ValidationEngine\Rules\DayTimeRule;
use ThreeLeaf\ValidationEngine\Rules\ValidationEngineRule;
use ThreeLeaf\ValidationEngine\Services\RuleService;

/** Test {@link RuleService}. */
class RuleServiceTest extends TestCase
{
    protected RuleService $ruleService;

    /** Test {@link RuleService::validateRules()} with valid rule. */
    #[Test]
    public function validateRules()
    {
        $rule = new Rule();
        $rule->rule_type = DayTimeRule::class;
        $rule->parameters = [];

        LaravelValidator::shouldReceive('make')->andReturnSelf();
        LaravelValidator::shouldReceive('passes')->andReturn(true);

        $isValid = $this->ruleService->validateRules([$rule], ['key' => 'value']);

        $this->assertTrue($isValid, 'The data should be valid with valid rules.');
    }

    /** Test {@link RuleService::validateRules()} with invalid rule. */
    #[Test]
    public function validateRulesInvalidRule()
    {
        $rule = new Rule();
        $rule->rule_type = DayTimeRule::class;
        $rule->parameters = ['endTime' => '00:01'];

        // Mock Laravel Validator to fail
        LaravelValidator::shouldReceive('make')->andReturnSelf();
        LaravelValidator::shouldReceive('passes')->andReturn(false);

        $isValid = $this->ruleService->validateRules([$rule], ['key' => 'invalid_value']);

        $this->assertFalse($isValid, 'The data should be invalid with invalid rules.');
    }

    /** Test {@link RuleService::compileRule()} compiles valid rule. */
    #[Test]
    public function compileRule()
    {
        $rule = new Rule();
        $rule->rule_type = DayTimeRule::class;
        $rule->parameters = ['startTime' => '09:00'];

        $ruleInstanceMock = $this->mock(ValidationRule::class);

        /* Bind the rule type class to the container */
        $this->app->bind($rule->rule_type, function () use ($ruleInstanceMock) {
            return $ruleInstanceMock;
        });

        $compiledRule = $this->ruleService->compileRule($rule);

        $this->assertInstanceOf(ValidationRule::class, $compiledRule, 'The rule should be compiled successfully.');
    }

    /** Test {@link RuleService::compileRule()} returns null when compilation fails. */
    #[Test]
    public function compileRuleInvalidRule()
    {
        $rule = new Rule();
        $rule->setRawAttributes(['rule_type' => 'InvalidClass']);
        $rule->parameters = ['param' => 'invalid_value'];

        Log::shouldReceive('error')->once();

        $compiledRule = $this->ruleService->compileRule($rule);

        $this->assertNull($compiledRule, 'The rule should return null if an exception occurs.');
    }

    /** Test that {@link RuleService::compileRule()} converts the value of an enum case, as stored JSON contains it. */
    #[Test]
    public function compileRuleWithEnumValue()
    {
        $rule = new Rule(['rule_type' => DayOfWeekRule::class, 'parameters' => ['dayOfWeek' => 'Monday']]);

        $compiledRule = $this->ruleService->compileRule($rule);

        $this->assertInstanceOf(DayOfWeekRule::class, $compiledRule);
        $this->assertSame(DayOfWeek::MONDAY, $compiledRule->dayOfWeek);
    }

    /** Test that {@link RuleService::compileRule()} does not build a class that is not a rule. */
    #[Test]
    public function compileRuleRefusesOtherClasses()
    {
        $rule = new Rule();
        $rule->setRawAttributes(['rule_type' => RuleService::class, 'parameters' => '{}']);
        $built = false;
        $this->app->bind(RuleService::class, function () use (&$built) {
            $built = true;
        });
        Log::shouldReceive('error')->once();

        $this->assertNull($this->ruleService->compileRule($rule));
        $this->assertFalse($built, 'The container should not build the class.');
    }

    /** Test that both ways to build a rule use the make() method of a class that has its own. */
    #[Test]
    public function ownMakeMethodIsUsed()
    {
        $rule = new Rule(['rule_type' => RuleWithOwnMake::class, 'parameters' => ['list' => 'bad']]);

        $this->assertFalse($rule->instantiateRule()->isValidFor('bad'));
        $this->assertFalse($this->ruleService->compileRule($rule)->isValidFor('bad'));
        $this->assertTrue($this->ruleService->compileRule($rule)->isValidFor('good'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->ruleService = app(RuleService::class);
    }
}

/** A rule class of an application that takes other names than its constructor. */
class RuleWithOwnMake extends ValidationEngineRule
{
    public function __construct(private readonly string $refused = '')
    {
    }

    /** {@inheritDoc} */
    public static function make(array $attributes): static
    {
        return new static($attributes['list']);
    }

    /** {@inheritDoc} */
    public static function unknownAttributes(array $attributes): array
    {
        return array_values(array_diff(array_keys($attributes), ['list']));
    }

    /** {@inheritDoc} */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === $this->refused) {
            $fail("The $attribute is refused.");
        }
    }
}
