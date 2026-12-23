<?php

namespace Tests\Feature\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\TestCase;
use ThreeLeaf\ValidationEngine\Enums\ActiveStatus;
use ThreeLeaf\ValidationEngine\Models\Rule;
use ThreeLeaf\ValidationEngine\Models\Validator;
use ThreeLeaf\ValidationEngine\Models\ValidatorRule;
use ThreeLeaf\ValidationEngine\Rules\OneOfRule;
use ThreeLeaf\ValidationEngine\Services\RuleService;
use ThreeLeaf\ValidationEngine\Services\ValidatorService;

/** Test which rules a {@link Validator} evaluates, and in which order. */
class RuleSelectionTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '00000000-0000-4000-8000-00000000000';

    private Validator $validator;

    /** Test that the order number decides, not the order of the rows or of the IDs. */
    #[Test]
    public function rulesAreInOrder()
    {
        $this->addRule('1', 30);
        $this->addRule('2', 10);
        $this->addRule('3', 20);

        $this->assertSame(['2', '3', '1'], $this->attributes('rules'));
        $this->assertSame(['2', '3', '1'], $this->attributes('allRules'));
    }

    /** Test that rules with the same order number are in the order of their IDs. */
    #[Test]
    public function tiesAreInTheOrderOfTheIds()
    {
        $this->addRule('3', 1);
        $this->addRule('1', 1);
        $this->addRule('4', 0);
        $this->addRule('2', 1);

        $this->assertSame(['4', '1', '2', '3'], $this->attributes('rules'));

        /* SQLite reads the join table in the order of its key, so the rows alone do not prove the second column. */
        $this->assertSame(
            ['v_validator_rules.order_number', 'v_validator_rules.rule_id'],
            array_column($this->validator->rules()->getQuery()->getQuery()->orders, 'column'),
        );
    }

    /** Test that only <code>allRules()</code> contains the inactive rules, with their pivot columns. */
    #[Test]
    public function inactiveRulesAreOnlyInAllRules()
    {
        $this->addRule('1', 2);
        $this->addRule('2', 1, ActiveStatus::INACTIVE);

        $this->assertSame(['1'], $this->attributes('rules'));
        $this->assertSame(['2', '1'], $this->attributes('allRules'));

        $pivot = $this->validator->allRules->first()->pivot;
        $this->assertSame(ActiveStatus::INACTIVE->value, $pivot->active_status);
        $this->assertEquals(1, $pivot->order_number);
    }

    /** Test that eager loading gives the same rules. */
    #[Test]
    public function eagerLoadedRulesAreFilteredAndInOrder()
    {
        $this->addRule('1', 3);
        $this->addRule('2', 2, ActiveStatus::INACTIVE);
        $this->addRule('3', 1);

        $loaded = Validator::query()->with(['rules', 'allRules'])->find($this->validator->validator_id);

        $this->assertSame(['3', '1'], $loaded->rules->pluck('attribute')->all());
        $this->assertSame(['3', '2', '1'], $loaded->allRules->pluck('attribute')->all());
    }

    /** Test that the service evaluates the active rules in order. */
    #[Test]
    public function serviceEvaluatesActiveRulesInOrder()
    {
        $this->addRule('1', 3);
        $this->addRule('2', 1);
        $this->addRule('3', 2, ActiveStatus::INACTIVE);

        $ruleService = Mockery::mock(RuleService::class);
        $ruleService->shouldReceive('validateRules')
            ->once()
            ->withArgs(fn(array $rules) => array_column($rules, 'attribute') === ['2', '1'])
            ->andReturn(true);

        $this->assertTrue((new ValidatorService($ruleService))->runValidator($this->validator, []));
    }

    /** Test that an inactive rule cannot refuse data, on every path that evaluates a validator. */
    #[Test]
    public function inactiveRuleDoesNotRefuse()
    {
        $this->addRule('1', 1);
        $this->addRule('2', 2, ActiveStatus::INACTIVE);
        $data = ['1' => 'yes', '2' => 'no'];

        $this->assertResult(true, $data);

        $this->setStatus('2', ActiveStatus::ACTIVE);
        $this->assertResult(false, $data);
    }

    /** Test that a validator whose rules are all inactive accepts nothing. */
    #[Test]
    public function validatorWithOnlyInactiveRulesRefuses()
    {
        $this->addRule('1', 1);
        $this->assertResult(true, ['1' => 'yes']);

        $this->setStatus('1', ActiveStatus::INACTIVE);
        $this->assertResult(false, ['1' => 'yes']);
    }

    /** Test that a validator that never had a rule accepts nothing. */
    #[Test]
    public function validatorWithoutRulesRefuses()
    {
        $this->assertResult(false, ['1' => 'yes']);
    }

    /** Test that the API that manages the rules shows the inactive ones. */
    #[Test]
    public function apiListsInactiveRules()
    {
        $this->addRule('1', 1);
        $this->addRule('2', 2, ActiveStatus::INACTIVE);

        $this->getJson('/api/validator-rules')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['rule_id' => self::ID . '2', 'active_status' => 'Inactive']);
        $this->getJson("/api/validator-rules/{$this->validator->validator_id}/" . self::ID . '2')->assertOk();
        $this->getJson('/api/rules')->assertOk()->assertJsonCount(2);
    }

    /** Test that <code>detach()</code> removes the inactive rules only through <code>allRules()</code>. */
    #[Test]
    public function detachFollowsTheRelation()
    {
        $this->addRule('1', 1);
        $this->addRule('2', 2, ActiveStatus::INACTIVE);

        $this->validator->rules()->detach();
        $this->assertSame([self::ID . '2'], ValidatorRule::query()->pluck('rule_id')->all());

        $this->validator->allRules()->detach();
        $this->assertDatabaseCount(ValidatorRule::TABLE_NAME, 0);
    }

    /** Test the other writes: an inactive rule is ignored or refused through <code>rules()</code> only. */
    #[Test]
    public function writesFollowTheRelation()
    {
        $this->addRule('1', 1, ActiveStatus::INACTIVE);
        $id = self::ID . '1';

        $this->assertSame(0, $this->validator->rules()->updateExistingPivot($id, ['order_number' => 5]));
        $this->assertSame(1, $this->validator->allRules()->updateExistingPivot($id, ['order_number' => 5]));

        $this->validator->allRules()->sync([$id]);
        $this->assertDatabaseHas(ValidatorRule::TABLE_NAME, ['rule_id' => $id, 'active_status' => 'Inactive']);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->validator->rules()->sync([$id]);
    }

    /** Test that <code>reorder()</code> lets the ID methods find every rule. */
    #[Test]
    public function reorderedRulesCanBeReadById()
    {
        foreach (['4', '3', '2', '1'] as $order => $name) {
            $this->addRule($name, $order);
        }

        $ids = $this->validator->allRules()->reorder()->lazyById(2)->pluck('attribute')->all();

        $this->assertSame(['1', '2', '3', '4'], $ids);
    }

    /** Test that the first failure ends the evaluation, so a later rule cannot raise an error. */
    #[Test]
    public function firstFailureEndsTheEvaluation()
    {
        $this->addRule('1', 2);
        $this->addRule('2', 1);
        Rule::query()->where('rule_id', self::ID . '1')->update(['rule_type' => 'Missing\\Rule']);

        $this->assertResult(false, ['2' => 'no']);

        $this->expectException(InvalidArgumentException::class);
        app(ValidatorService::class)->runValidator($this->validator, ['2' => 'yes']);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->validator = Validator::create(['name' => 'selection', 'active_status' => ActiveStatus::ACTIVE]);
    }

    /**
     * Add a rule that accepts only <code>yes</code>.
     *
     * @param string       $name   One digit: the end of the rule ID, and the attribute of the rule.
     * @param int          $order  The order number.
     * @param ActiveStatus $status The status of the rule in the validator.
     */
    private function addRule(string $name, int $order, ActiveStatus $status = ActiveStatus::ACTIVE): void
    {
        $rule = (new Rule())->forceFill([
            'rule_id' => self::ID . $name,
            'attribute' => $name,
            'rule_type' => OneOfRule::class,
            'parameters' => ['allowedValues' => ['yes']],
        ]);
        $rule->save();

        ValidatorRule::create([
            'validator_id' => $this->validator->validator_id,
            'rule_id' => $rule->rule_id,
            'order_number' => $order,
            'active_status' => $status,
        ]);
    }

    /** Change the status of a rule in the validator. */
    private function setStatus(string $name, ActiveStatus $status): void
    {
        ValidatorRule::query()->where('rule_id', self::ID . $name)->update(['active_status' => $status]);
    }

    /**
     * Get the attributes of the rules of a relation, read from the database.
     *
     * @return string[] The attributes in the order of the relation.
     */
    private function attributes(string $relation): array
    {
        return $this->validator->{$relation}()->get()->pluck('attribute')->all();
    }

    /** Check the result of the service, by model, ID and name, and of the API. */
    private function assertResult(bool $expected, array $data): void
    {
        $service = app(ValidatorService::class);

        $this->assertSame($expected, $service->runValidator($this->validator, $data));
        $this->assertSame($expected, $service->runValidatorById($this->validator->validator_id, $data));
        $this->assertSame($expected, $service->runValidatorById('selection', $data));
        $this->postJson('/api/validators/validate', ['validator_id' => 'selection'] + $data)
            ->assertStatus($expected ? 200 : 422)
            ->assertExactJson(['success' => $expected]);
    }
}
