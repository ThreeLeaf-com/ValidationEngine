<?php

namespace Tests\Feature\Http\Controllers\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response as HttpCodes;
use Tests\Feature\TestCase;
use ThreeLeaf\ValidationEngine\Enums\ActiveStatus;
use ThreeLeaf\ValidationEngine\Http\Controllers\Api\ValidatorRuleController;
use ThreeLeaf\ValidationEngine\Models\Rule;
use ThreeLeaf\ValidationEngine\Models\Validator;
use ThreeLeaf\ValidationEngine\Models\ValidatorRule;

/** Test {@link ValidatorRuleController}. */
class ValidatorRuleControllerTest extends TestCase
{
    use RefreshDatabase;

    /** Test {@link ValidatorRuleController::index()}. */
    #[Test]
    public function index()
    {
        ValidatorRule::factory()->count(3)->create();

        $response = $this->getJson('/api/validator-rules');

        $response->assertStatus(HttpCodes::HTTP_OK);
        $response->assertJsonCount(3);
    }

    /** Test {@link ValidatorRuleController::store()}. */
    #[Test]
    public function store()
    {
        $validator = Validator::factory()->create();
        $rule = Rule::factory()->create();
        $data = [
            Validator::PRIMARY_KEY => $validator->validator_id,
            Rule::PRIMARY_KEY => $rule->rule_id,
            'order_number' => 1,
            'active_status' => ActiveStatus::INACTIVE,
        ];

        $this->assertDatabaseMissing(ValidatorRule::TABLE_NAME, [
            Validator::PRIMARY_KEY => $validator->validator_id,
            Rule::PRIMARY_KEY => $rule->rule_id,
        ]);

        $response = $this->postJson('/api/validator-rules', $data);

        $response->assertStatus(HttpCodes::HTTP_CREATED);
        $response->assertJsonFragment($data);
        $this->assertDatabaseHas(ValidatorRule::TABLE_NAME, [
            Validator::PRIMARY_KEY => $validator->validator_id,
            Rule::PRIMARY_KEY => $rule->rule_id,
        ]);
    }

    /** Test {@link ValidatorRuleController::store()} with invalid Validator or Rule UUID. */
    #[Test]
    public function storeIntegrityConstraint()
    {
        $data = [
            Validator::PRIMARY_KEY => 'some-uuid',
            Rule::PRIMARY_KEY => 'some-rule-id',
            'order_number' => 1,
            'active_status' => ActiveStatus::INACTIVE,
        ];

        $response = $this->postJson('/api/validator-rules', $data);

        $response->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * Test {@link ValidatorRuleController::show()}.
     *
     * The other links share one of the two IDs, so the test fails when the controller uses one ID only.
     */
    #[Test]
    public function show()
    {
        foreach ($this->linksThatShareAnId() as $link) {
            $this->getJson($this->uri($link))
                ->assertStatus(HttpCodes::HTTP_OK)
                ->assertJson([
                    Validator::PRIMARY_KEY => $link->validator_id,
                    Rule::PRIMARY_KEY => $link->rule_id,
                    'order_number' => $link->order_number,
                ]);
        }
    }

    /** Test that {@link ValidatorRuleController::update()} changes the link with both IDs, and no other link. */
    #[Test]
    public function update()
    {
        $links = $this->linksThatShareAnId();

        foreach ($links as $index => $link) {
            $before = $this->storedLinks();
            $body = [
                Validator::PRIMARY_KEY => $link->validator_id,
                Rule::PRIMARY_KEY => $link->rule_id,
                'order_number' => 100 + $index,
                'active_status' => ActiveStatus::INACTIVE->value,
            ];

            $this->putJson($this->uri($link), $body)->assertStatus(HttpCodes::HTTP_OK)->assertJson($body);

            $expected = $before;
            $expected[$this->uri($link)] = [100 + $index, 'Inactive'];
            $this->assertSame($expected, $this->storedLinks());
        }
    }

    /**
     * Test that {@link ValidatorRuleController::destroy()} deletes the link with both IDs, and no other link.
     *
     * Each link is deleted while the others exist, because a lookup with one ID finds the correct link when it is the
     * first or the only one.
     *
     * @param int $index The link of {@link self::linksThatShareAnId()} to delete.
     */
    #[Test]
    #[TestWith([0])]
    #[TestWith([1])]
    #[TestWith([2])]
    public function destroy(int $index)
    {
        $link = $this->linksThatShareAnId()[$index];
        $expected = $this->storedLinks();
        unset($expected[$this->uri($link)]);
        $this->assertCount(2, $expected);

        $this->deleteJson($this->uri($link))->assertStatus(HttpCodes::HTTP_NO_CONTENT);

        $this->assertSame($expected, $this->storedLinks());
    }

    /** Test that a path without two UUIDs, or with unknown ones, gets 404 on every method. */
    #[Test]
    public function unknownLinkIsNotFound()
    {
        [$link] = $this->linksThatShareAnId();
        $body = ['order_number' => 9, 'active_status' => 'Active', 'validator_id' => 'abc', 'rule_id' => 'def'];

        foreach (['/api/validator-rules/abc/def', "/api/validator-rules/$link->validator_id/def", "/api/validator-rules/abc/$link->rule_id"] as $uri) {
            foreach (['GET', 'PUT', 'DELETE'] as $method) {
                $this->json($method, $uri, $body)->assertNotFound();
            }
        }
        $this->getJson("/api/validator-rules/$link->rule_id/$link->validator_id")->assertNotFound();
        $this->assertDatabaseCount(ValidatorRule::TABLE_NAME, 3);
    }

    /**
     * Changes that make a valid body invalid, and the fields that the error names.
     *
     * @return array<string, array{array<string, mixed>, string[]}>
     */
    public static function refusedChanges(): array
    {
        return [
            'validator_id is a list' => [['validator_id' => ['x']], ['validator_id']],
            'validator_id is not a UUID' => [['validator_id' => 'x'], ['validator_id']],
            'validator_id is missing' => [['validator_id' => null], ['validator_id']],
            'rule_id is a list' => [['rule_id' => ['x']], ['rule_id']],
            'rule_id is not a UUID' => [['rule_id' => 'x'], ['rule_id']],
            'rule_id is missing' => [['rule_id' => null], ['rule_id']],
            'order_number is a list' => [['order_number' => [1]], ['order_number']],
            'order_number is zero' => [['order_number' => 0], ['order_number']],
            'order_number does not fit the column' => [['order_number' => 2147483648], ['order_number']],
            'active_status is a list' => [['active_status' => ['Active']], ['active_status']],
            'active_status is unknown' => [['active_status' => 'On'], ['active_status']],
        ];
    }

    /**
     * Test that an invalid value gets 422 on POST and PUT, and changes nothing.
     *
     * @param array<string, mixed> $changes The changes to a valid body.
     * @param string[]             $fields  The fields that the error names.
     */
    #[Test]
    #[DataProvider('refusedChanges')]
    public function invalidValueIsRefused(array $changes, array $fields)
    {
        [$link] = $this->linksThatShareAnId();
        $body = ['order_number' => 50, 'active_status' => 'Active', 'validator_id' => $link->validator_id];
        $before = $this->storedLinks();

        $this->postJson('/api/validator-rules', array_merge($body, ['rule_id' => Rule::factory()->create()->rule_id], $changes))
            ->assertStatus(422)
            ->assertOnlyJsonValidationErrors($fields);
        $this->putJson($this->uri($link), array_merge($body, ['rule_id' => $link->rule_id], $changes))
            ->assertStatus(422)
            ->assertOnlyJsonValidationErrors($fields);
        $this->assertSame($before, $this->storedLinks());
    }

    /** Test that a UUID that does not exist gets 422, not an integrity error of the database. */
    #[Test]
    public function unknownIdIsRefused()
    {
        $validator = Validator::factory()->create();
        $rule = Rule::factory()->create();
        $body = [
            'validator_id' => $validator->validator_id,
            'rule_id' => $rule->rule_id,
            'order_number' => 1,
            'active_status' => 'Active',
        ];

        foreach (['validator_id', 'rule_id'] as $field) {
            $this->postJson('/api/validator-rules', array_merge($body, [$field => Str::uuid()->toString()]))
                ->assertStatus(422)
                ->assertOnlyJsonValidationErrors($field);
        }
        $this->assertDatabaseCount(ValidatorRule::TABLE_NAME, 0);
    }

    /** Test that a rule can be in a validator once only. */
    #[Test]
    public function secondLinkOfARuleIsRefused()
    {
        [$link] = $this->linksThatShareAnId();
        $body = ['validator_id' => $link->validator_id, 'rule_id' => $link->rule_id, 'order_number' => 50, 'active_status' => 'Active'];

        $this->postJson('/api/validator-rules', $body)
            ->assertStatus(422)
            ->assertOnlyJsonValidationErrors(['rule_id' => 'already associated']);
        $this->assertDatabaseCount(ValidatorRule::TABLE_NAME, 3);
    }

    /** Test that an update cannot point a link at another validator or rule. */
    #[Test]
    public function linkCannotChangeItsIds()
    {
        [$link, $sameValidator, $sameRule] = $this->linksThatShareAnId();
        $body = ['validator_id' => $link->validator_id, 'rule_id' => $link->rule_id, 'order_number' => 50, 'active_status' => 'Active'];
        $before = $this->storedLinks();

        $this->putJson($this->uri($link), array_merge($body, ['rule_id' => $sameValidator->rule_id]))
            ->assertStatus(422)
            ->assertOnlyJsonValidationErrors(['rule_id' => 'cannot be changed']);
        $this->putJson($this->uri($link), array_merge($body, ['validator_id' => $sameRule->validator_id]))
            ->assertStatus(422)
            ->assertOnlyJsonValidationErrors(['validator_id' => 'cannot be changed']);
        $this->assertSame($before, $this->storedLinks());
    }

    /** Test that text which is not a UUID does not reach an ID column, because PostgreSQL raises an error for it. */
    #[Test]
    public function malformedIdIsNotUsedInAQuery()
    {
        DB::enableQueryLog();

        $this->postJson('/api/validator-rules', [
            'validator_id' => 'malformed-id',
            'rule_id' => 'malformed-id',
            'order_number' => 1,
            'active_status' => 'Active',
        ])->assertStatus(422);

        $this->assertStringNotContainsString('malformed-id', json_encode(DB::getQueryLog()));
        $this->assertNotEmpty(DB::getQueryLog());
    }

    /** Test that two rules of one validator cannot have the same number, and that the largest number fits the column. */
    #[Test]
    public function orderNumberIsUniqueInAValidator()
    {
        [$link, $sameValidator, $sameRule] = $this->linksThatShareAnId();
        $body = ['active_status' => 'Active', 'validator_id' => $link->validator_id, 'rule_id' => $link->rule_id];

        $this->putJson($this->uri($link), $body + ['order_number' => $sameValidator->order_number])
            ->assertStatus(422)
            ->assertOnlyJsonValidationErrors('order_number');
        $this->putJson($this->uri($link), $body + ['order_number' => $sameRule->order_number])->assertOk();
        $this->putJson($this->uri($link), $body + ['order_number' => $sameRule->order_number])->assertOk();
        $this->putJson($this->uri($link), $body + ['order_number' => 2147483647])->assertOk();

        /* Another rule in another validator can have the same number, on POST and on PUT. */
        $other = [
            'active_status' => 'Active',
            'validator_id' => Validator::factory()->create()->validator_id,
            'rule_id' => Rule::factory()->create()->rule_id,
            'order_number' => $sameValidator->order_number,
        ];
        $this->postJson('/api/validator-rules', $other)->assertCreated();
        $this->putJson("/api/validator-rules/{$other['validator_id']}/{$other['rule_id']}", $other)->assertOk();
        $this->postJson('/api/validator-rules', array_merge($other, ['rule_id' => Rule::factory()->create()->rule_id]))
            ->assertStatus(422)
            ->assertOnlyJsonValidationErrors('order_number');
    }

    /**
     * Create a link, a link with the same validator and a link with the same rule.
     *
     * @return ValidatorRule[] The links, with the numbers 1 to 3.
     */
    private function linksThatShareAnId(): array
    {
        $link = ValidatorRule::factory()->create(['order_number' => 1, 'active_status' => ActiveStatus::ACTIVE]);

        return [
            $link,
            ValidatorRule::factory()->create([
                'validator_id' => $link->validator_id,
                'order_number' => 2,
                'active_status' => ActiveStatus::ACTIVE,
            ]),
            ValidatorRule::factory()->create([
                'rule_id' => $link->rule_id,
                'order_number' => 3,
                'active_status' => ActiveStatus::ACTIVE,
            ]),
        ];
    }

    /** Get the API path of a link. */
    private function uri(ValidatorRule $link): string
    {
        return "/api/validator-rules/$link->validator_id/$link->rule_id";
    }

    /**
     * Get every stored link.
     *
     * @return array<string, array{int, string}> The number and the status, by API path.
     */
    private function storedLinks(): array
    {
        return ValidatorRule::query()->orderBy('validator_id')->orderBy('rule_id')->get()
            ->mapWithKeys(fn(ValidatorRule $link) => [$this->uri($link) => [(int)$link->order_number, $link->getRawOriginal('active_status')]])
            ->all();
    }
}
