<?php

namespace Tests\Feature\OpenApi;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use OpenApi\Generator;
use OpenApi\Utils\SourceFinder;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Tests\Feature\TestCase;
use ThreeLeaf\ValidationEngine\Enums\ActiveStatus;
use ThreeLeaf\ValidationEngine\Rules\DayTimeRule;
use ThreeLeaf\ValidationEngine\Rules\EnumRule;

/** Test that the OpenAPI schemas in src/ describe the JSON that the API returns. */
class OpenApiSchemaTest extends TestCase
{
    use RefreshDatabase;

    /** Test the Rule schema, with parameters and without. */
    #[Test]
    public function ruleResponsesMatchTheSchema()
    {
        $body = [
            'attribute' => 'status',
            'rule_type' => EnumRule::class,
            'parameters' => ['enumClass' => ActiveStatus::class],
        ];
        $this->assertResource('Rule', '/api/rules', 'rule_id', $body);
        $this->assertResource('Rule', '/api/rules', 'rule_id', ['attribute' => 'day', 'rule_type' => DayTimeRule::class]);
    }

    /** Test the Validator schema. */
    #[Test]
    public function validatorResponsesMatchTheSchema()
    {
        $this->assertResource('Validator', '/api/validators', 'validator_id', ['name' => 'example']);
    }

    /** Test the ValidatorRule schema. */
    #[Test]
    public function validatorRuleResponsesMatchTheSchema()
    {
        $rule = $this->postJson('/api/rules', ['attribute' => 'day', 'rule_type' => DayTimeRule::class]);
        $validator = $this->postJson('/api/validators', ['name' => 'example']);
        $body = [
            'validator_id' => $validator->json('validator_id'),
            'rule_id' => $rule->json('rule_id'),
            'order_number' => 1,
            'active_status' => 'Active',
        ];

        $created = $this->postJson('/api/validator-rules', $body)->assertCreated();
        $this->assertMatchesSchema('ValidatorRule', json_decode($created->content()));

        $path = "/api/validator-rules/{$body['validator_id']}/{$body['rule_id']}";
        $this->assertMatchesSchema('ValidatorRule', json_decode($this->getJson($path)->assertOk()->content()));
        $this->assertMatchesSchema('ValidatorRule', json_decode($this->putJson($path, $body)->assertOk()->content()));
        $this->assertMatchesSchema('ValidatorRule', json_decode($this->getJson('/api/validator-rules')->content())[0]);
    }

    /** Test that an update takes the request schema, because a client does not send timestamps. */
    #[Test]
    public function validatorRuleUpdateTakesTheRequestSchema()
    {
        $document = $this->document();
        $path = $document->paths->{'/api/validator-rules/{validator_id}/{rule_id}'};

        $this->assertSame(
            '#/components/schemas/ValidatorRuleRequest',
            $path->put->requestBody->content->{'application/json'}->schema->{'$ref'},
        );
    }

    /** Test that the schema of the request makes the parameters an optional object. */
    #[Test]
    public function ruleRequestParametersAreAnOptionalObject()
    {
        $schema = $this->document()->components->schemas->RuleRequest;

        $this->assertSame('object', $schema->properties->parameters->type);
        $this->assertTrue($schema->properties->parameters->nullable);
        $this->assertSame(['attribute', 'rule_type'], $schema->required);
    }

    /**
     * Assert that the responses to create, show, update and list match a schema.
     *
     * @param string               $schema The schema name.
     * @param string               $path   The path of the collection.
     * @param string               $key    The name of the ID.
     * @param array<string, mixed> $body   A valid request body.
     */
    private function assertResource(string $schema, string $path, string $key, array $body): void
    {
        $created = json_decode($this->postJson($path, $body)->assertCreated()->content());
        $this->assertMatchesSchema($schema, $created);

        $item = "$path/{$created->$key}";
        $this->assertMatchesSchema($schema, json_decode($this->getJson($item)->assertOk()->content()));
        $this->assertMatchesSchema($schema, json_decode($this->putJson($item, $body)->assertOk()->content()));

        $list = json_decode($this->getJson($path)->assertOk()->content());
        $this->assertNotEmpty($list);
        foreach ($list as $listed) {
            $this->assertMatchesSchema($schema, $listed);
        }
    }

    /**
     * Assert that a JSON object has every required property, no undocumented property, and the documented types.
     *
     * @param string   $schema The schema name.
     * @param stdClass $actual The JSON object.
     */
    private function assertMatchesSchema(string $schema, stdClass $actual): void
    {
        $schemas = $this->document()->components->schemas;
        $documented = $schemas->$schema;

        $this->assertSame([], array_diff($documented->required, array_keys((array)$actual)), "$schema: missing properties");

        foreach ($actual as $name => $value) {
            $this->assertObjectHasProperty($name, $documented->properties, "$schema: undocumented property");
            $property = $documented->properties->$name;
            if (isset($property->{'$ref'})) {
                $property = $schemas->{basename($property->{'$ref'})};
            }
            if ($value === null && ($property->nullable ?? false)) {
                continue;
            }

            $this->assertSame($property->type, gettype($value), "$schema.$name");
            if (($property->format ?? null) === 'date-time') {
                $this->assertNotFalse(Carbon::createFromFormat('Y-m-d\TH:i:s.uP', $value), "$schema.$name");
            }
        }
    }

    /**
     * Generate the OpenAPI document from src/.
     *
     * @return stdClass The decoded document.
     */
    private function document(): stdClass
    {
        $document = (new Generator())->generate(new SourceFinder([__DIR__ . '/../../../src']), validate: false);

        return json_decode($document->toJson());
    }
}
