<?php

namespace Tests\Feature\Http\Controllers\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response as HttpCodes;
use Tests\Feature\TestCase;
use ThreeLeaf\ValidationEngine\Enums\ActiveStatus;
use ThreeLeaf\ValidationEngine\Http\Controllers\Api\ValidatorController;
use ThreeLeaf\ValidationEngine\Models\Rule;
use ThreeLeaf\ValidationEngine\Models\Validator;
use ThreeLeaf\ValidationEngine\Models\ValidatorRule;
use ThreeLeaf\ValidationEngine\Rules\DayTimeRule;
use ThreeLeaf\ValidationEngine\Rules\OneOfRule;
use ThreeLeaf\ValidationEngine\Services\ValidatorService;

/** Test {@link ValidatorController}. */
class ValidatorControllerTest extends TestCase
{
    use RefreshDatabase;
    use WithFaker;

    /** Test {@link ValidatorController::index()}. */
    #[Test]
    public function index()
    {
        Validator::factory()->count(3)->create();

        $response = $this->getJson('/api/validators');

        $response->assertStatus(HttpCodes::HTTP_OK);
        $response->assertJsonCount(3);
    }

    /** Test {@link ValidatorController::store()}. */
    #[Test]
    public function store()
    {
        $data = [
            'name' => 'Test Validator',
            'description' => 'A test validator',
        ];

        $response = $this->postJson('/api/validators', $data);

        $response->assertStatus(HttpCodes::HTTP_CREATED);
        $response->assertJsonFragment($data);
        $this->assertDatabaseHas(Validator::TABLE_NAME, ['name' => 'Test Validator']);
    }

    /** Test {@link ValidatorController::show()}. */
    #[Test]
    public function show()
    {
        $validator = Validator::factory()->create();

        $response = $this->getJson("/api/validators/$validator->validator_id");

        $response->assertStatus(HttpCodes::HTTP_OK);
        $response->assertJsonFragment(['name' => $validator->name]);
    }

    /** Test {@link ValidatorController::update()}. */
    #[Test]
    public function update()
    {
        $validator = Validator::factory()->create();
        $newName = $this->faker()->name();

        $updatedData = [
            'name' => $newName,
            'description' => 'An updated description',
        ];

        $this->assertDatabaseHas(Validator::TABLE_NAME, ['name' => $validator->name]);
        $this->assertDatabaseMissing(Validator::TABLE_NAME, ['name' => $newName]);

        $response = $this->putJson("/api/validators/$validator->validator_id", $updatedData);

        $response->assertStatus(HttpCodes::HTTP_OK);
        $response->assertJsonFragment($updatedData);
        $this->assertDatabaseHas(Validator::TABLE_NAME, ['name' => $newName]);
        $this->assertDatabaseMissing(Validator::TABLE_NAME, ['name' => $validator->name]);
    }

    /** Test {@link ValidatorController::destroy()}. */
    #[Test]
    public function destroy()
    {
        $validator = Validator::factory()->create();

        $response = $this->deleteJson("/api/validators/$validator->validator_id");

        $response->assertStatus(HttpCodes::HTTP_NO_CONTENT);
        $this->assertDatabaseMissing(Validator::TABLE_NAME, [Validator::PRIMARY_KEY => $validator->validator_id]);
    }

    /**
     * Test
     * Positive test for {@link ValidatorController::doValidation()}.
     * Test that the validation passes for valid data and validator.
     */
    #[Test]
    public function validatePasses()
    {
        $validator = Validator::factory()->create(['name' => 'StateValidator', 'active_status' => ActiveStatus::ACTIVE]);
        $rule = Rule::factory()->create();
        ValidatorRule::factory()->create([
            Validator::PRIMARY_KEY => $validator->validator_id,
            Rule::PRIMARY_KEY => $rule->rule_id,
            'order_number' => 1,
        ]);

        $data = ['key' => 'valid_value'];

        /* Mocking the runValidator method to return true (validation passes) */
        $this->partialMock(ValidatorService::class, function ($mock) use ($validator, $data) {
            $mock->shouldReceive('runValidator')
                ->andReturn(true);
        });

        $response = $this->postJson('/api/validators/validate', ['validator_id' => $validator->validator_id] + $data);

        $response->assertStatus(HttpCodes::HTTP_OK);
        $response->assertJson(['success' => true]);
    }

    /**
     * Test
     * Negative test for {@link ValidatorController::doValidation()}.
     * Test that the validation fails for invalid data.
     */
    #[Test]
    public function validateFails()
    {
        $validator = Validator::factory()->create(['name' => 'StateValidator', 'active_status' => ActiveStatus::ACTIVE]);
        $rule = Rule::factory()->create();
        ValidatorRule::factory()->create([
            Validator::PRIMARY_KEY => $validator->validator_id,
            Rule::PRIMARY_KEY => $rule->rule_id,
            'order_number' => 1,
        ]);

        $data = ['key' => 'invalid_value'];

        /* Mocking the runValidator method to return false (validation fails) */
        $this->partialMock(ValidatorService::class, function ($mock) use ($validator, $data) {
            $mock->shouldReceive('runValidator')
                ->andReturn(false);
            $mock->shouldReceive('getErrors')
                ->andReturn(['key' => ['Validation error']]);
        });

        $response = $this->postJson('/api/validators/validate', ['validator_id' => $validator->validator_id] + $data);

        $response->assertStatus(HttpCodes::HTTP_UNPROCESSABLE_ENTITY);
        $response->assertJson(['success' => false]);
    }

    /**
     * Bodies that the API refuses, and the field that the error names.
     *
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function refusedBodies(): array
    {
        return [
            'description is longer than the column' => [['name' => 'a', 'description' => str_repeat('é', 256)], 'description'],
            'name is longer than the column' => [['name' => str_repeat('a', 256)], 'name'],
            'name is a list' => [['name' => ['a']], 'name'],
            'name is missing' => [[], 'name'],
        ];
    }

    /**
     * Test that a body which does not fit the table gets 422 on POST and PUT.
     *
     * @param array<string, mixed> $body  The body.
     * @param string               $field The field that the error names.
     */
    #[Test]
    #[DataProvider('refusedBodies')]
    public function bodyThatDoesNotFitIsRefused(array $body, string $field)
    {
        $validator = Validator::create(['name' => 'stored']);

        $this->postJson('/api/validators', $body)->assertStatus(422)->assertOnlyJsonValidationErrors($field);
        $this->putJson("/api/validators/$validator->validator_id", $body)->assertStatus(422)->assertOnlyJsonValidationErrors($field);
        $this->assertDatabaseCount(Validator::TABLE_NAME, 1);
    }

    /** Test that text which is not UTF-8 gets 422, because the API could not show the row. */
    #[Test]
    public function textThatIsNotUtf8IsRefused()
    {
        $headers = ['Accept' => 'application/json'];

        $this->post('/api/validators', ['name' => "\xFF"], $headers)->assertStatus(422)->assertOnlyJsonValidationErrors('name');
        $this->post('/api/validators', ['name' => 'a', 'description' => "\xFF"], $headers)
            ->assertStatus(422)
            ->assertOnlyJsonValidationErrors('description');
        $this->assertDatabaseCount(Validator::TABLE_NAME, 0);
    }

    /** Test that text with a NUL character gets 422, because PostgreSQL stores only the part before it. */
    #[Test]
    public function textWithNulIsRefused()
    {
        $validator = Validator::create(['name' => 'stored']);

        foreach (['name' => ['name' => "a\0b"], 'description' => ['name' => 'a', 'description' => "a\0b"]] as $field => $body) {
            $this->postJson('/api/validators', $body)->assertStatus(422)->assertOnlyJsonValidationErrors($field);
            $this->putJson("/api/validators/$validator->validator_id", $body)->assertStatus(422)->assertOnlyJsonValidationErrors($field);
        }
        $this->assertDatabaseCount(Validator::TABLE_NAME, 1);
    }

    /** Test that the longest description fits the column. */
    #[Test]
    public function longestDescriptionIsStored()
    {
        $description = str_repeat('é', 255);

        $this->postJson('/api/validators', ['name' => 'a', 'description' => $description])
            ->assertCreated()
            ->assertJsonPath('description', $description);
        $this->assertDatabaseHas(Validator::TABLE_NAME, ['description' => $description]);
    }

    /** Test that a name is unique, and that a validator can keep its own name. */
    #[Test]
    public function nameIsUnique()
    {
        Validator::create(['name' => 'first']);
        $second = Validator::create(['name' => 'second']);

        $this->postJson('/api/validators', ['name' => 'first'])->assertStatus(422)->assertOnlyJsonValidationErrors('name');
        foreach (['PUT', 'PATCH'] as $method) {
            $this->json($method, "/api/validators/$second->validator_id", ['name' => 'first'])->assertStatus(422);
            $this->json($method, "/api/validators/$second->validator_id", ['name' => 'second'])->assertOk();
        }
    }

    /** Test that data without a usable validator ID is refused, not an error. */
    #[Test]
    public function validateWithoutAValidatorIsRefused()
    {
        foreach ([[], ['validator_id' => null], ['validator_id' => ['a']], ['validator_id' => true], ['validator_id' => 'unknown']] as $body) {
            $this->postJson('/api/validators/validate', $body)->assertStatus(422)->assertExactJson(['success' => false]);
        }

        DB::enableQueryLog();
        $this->post('/api/validators/validate', ['validator_id' => "\xFF"])->assertStatus(422)->assertExactJson(['success' => false]);
        $this->postJson('/api/validators/validate', ['validator_id' => "a\0b"])->assertStatus(422)->assertExactJson(['success' => false]);
        $this->assertSame([], DB::getQueryLog(), 'Text that a database cannot hold should not reach it.');
    }

    /** Test that the data to judge can also be form fields or a part of the query string. */
    #[Test]
    public function validateReadsFormFieldsAndTheQuery()
    {
        $validator = Validator::create(['name' => 'day']);
        ValidatorRule::create([
            'validator_id' => $validator->validator_id,
            'rule_id' => Rule::create([
                'attribute' => 'day',
                'rule_type' => OneOfRule::class,
                'parameters' => ['allowedValues' => ['Monday']],
            ])->rule_id,
        ]);

        foreach (['Monday' => 200, 'Tuesday' => 422] as $day => $status) {
            $this->post('/api/validators/validate', ['validator_id' => 'day', 'day' => $day])->assertStatus($status);
            $this->postJson("/api/validators/validate?day=$day", ['validator_id' => 'day'])->assertStatus($status);
        }
    }

    /** Test that a client can send the name of a validator, also a name that is a number. */
    #[Test]
    public function validateFindsAValidatorByName()
    {
        $validator = Validator::create(['name' => '2026']);
        ValidatorRule::create([
            'validator_id' => $validator->validator_id,
            'rule_id' => Rule::create(['attribute' => 'time', 'rule_type' => DayTimeRule::class])->rule_id,
        ]);

        foreach (['2026', 2026, $validator->validator_id] as $id) {
            $this->postJson('/api/validators/validate', ['validator_id' => $id])->assertOk()->assertExactJson(['success' => true]);
        }
    }
}
