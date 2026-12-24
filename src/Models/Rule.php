<?php

namespace ThreeLeaf\ValidationEngine\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use ReflectionClass;
use ThreeLeaf\ValidationEngine\Casts\ClassCast;
use ThreeLeaf\ValidationEngine\Casts\ParametersCast;
use ThreeLeaf\ValidationEngine\Constants\ValidatorEngineConstants;
use ThreeLeaf\ValidationEngine\Rules\ValidationEngineRule;
use Throwable;

/**
 * Rule model for managing validation rule configurations.
 *
 * @property string                      $rule_id    The unique ID of the rule
 * @property string                      $attribute  The attribute being validated, e.g., 'state' or 'date_time'
 * @property string|ValidationEngineRule $rule_type  The fully qualified class name of the rule, which must extend {@link ValidationEngineRule}
 * @property array                       $parameters The constructor arguments of the rule class, by parameter name
 *
 * @mixin Builder
 * @method static static create(array $attributes = []) Create a new model instance.
 * @method static static find(mixed $id) Find a model by its primary key.
 * @method static static query() Begin querying the model.
 */
#[OA\Schema(
    schema: 'Rule',
    required: ['rule_id', 'attribute', 'rule_type', 'parameters', 'created_at', 'updated_at'],
    properties: [
        new OA\Property(
            property: 'rule_id',
            type: 'string',
            format: 'uuid',
            description: 'The UUID primary key of the rule',
            example: '123e4567-e89b-12d3-a456-426614174000',
        ),
        new OA\Property(
            property: 'attribute',
            type: 'string',
            description: 'The attribute being validated, e.g., \'state\' or \'date_time\'',
            example: 'state',
        ),
        new OA\Property(
            property: 'rule_type',
            type: 'string',
            description: 'The fully qualified class name of the rule, which must extend ValidationEngineRule',
            example: 'ThreeLeaf\\ValidationEngine\\Rules\\EnumRule',
        ),
        new OA\Property(
            property: 'parameters',
            type: 'object',
            description: 'The constructor arguments of the rule class, by parameter name. Empty when the rule uses its defaults.',
            example: [
                'enumClass' => 'ThreeLeaf\\ValidationEngine\\Enums\\DayOfWeek',
                'allowedValues' => ['Monday', 'Wednesday', 'Friday'],
            ],
            additionalProperties: true,
        ),
        new OA\Property(
            property: 'created_at',
            type: 'string',
            format: 'date-time',
            description: 'The time when the rule was created',
            example: '2026-12-23T10:35:03.000000Z',
        ),
        new OA\Property(
            property: 'updated_at',
            type: 'string',
            format: 'date-time',
            description: 'The time when the rule was last updated',
            example: '2026-12-23T10:35:03.000000Z',
        ),
    ],
)]
class Rule extends Model
{
    use HasUuids;
    use HasFactory;

    public const TABLE_NAME = ValidatorEngineConstants::TABLE_PREFIX . 'rules';

    public const PRIMARY_KEY = 'rule_id';

    protected $table = self::TABLE_NAME;

    protected $primaryKey = self::PRIMARY_KEY;

    protected $fillable = [
        'attribute',
        'rule_type',
        'parameters',
    ];

    protected $casts = [
        'rule_type' => ClassCast::class . ':' . ValidationEngineRule::class,
        'parameters' => ParametersCast::class,
    ];

    /** @var array<string, string> The stored values of a rule that does not set them. */
    protected $attributes = [
        'parameters' => '{}',
    ];

    /**
     * Check that a value names a rule class that can be instantiated.
     *
     * An abstract class is refused, {@link ValidationEngineRule} included.
     *
     * @param mixed $class The value to check.
     *
     * @return bool True if the value names a concrete subclass of {@link ValidationEngineRule}.
     */
    public static function isRuleClass(mixed $class): bool
    {
        try {
            return is_string($class)
                && class_exists($class)
                && is_subclass_of($class, ValidationEngineRule::class)
                && (new ReflectionClass($class))->isInstantiable();
        } catch (Throwable) {
            /* PHP cannot load the class, for example because its optional parent package is not installed. */
            return false;
        }
    }

    /**
     * Check that the stored row describes a rule object.
     *
     * A list is refused, because it has no parameter names. A rule class ignores such values, and one with defaults for
     * every argument then accepts everything. A name that the class does not have is refused for the same reason: the
     * argument with the misspelled name would get its default value.
     *
     * @throws InvalidArgumentException If the type is not a concrete rule class, or the parameters are not named or have
     *                                  a name that the class does not know.
     */
    public function assertInstantiable(): void
    {
        if (!self::isRuleClass($this->rule_type)) {
            throw new InvalidArgumentException("Invalid rule type: $this->rule_type must be a concrete class that extends ValidationEngineRule.");
        }

        if (!ParametersCast::isNamed($this->parameters)) {
            throw new InvalidArgumentException("Invalid parameters: rule $this->rule_id does not contain a JSON object.");
        }

        $unknown = $this->rule_type::unknownAttributes($this->parameters);
        if ($unknown !== []) {
            throw new InvalidArgumentException("Invalid parameters: rule $this->rule_id has unknown names: " . implode(', ', $unknown) . '.');
        }
    }

    /**
     * Instantiate the corresponding ValidationEngineRule using the stored rule_type and parameters.
     *
     * @return ValidationEngineRule
     * @throws InvalidArgumentException
     */
    public function instantiateRule(): ValidationEngineRule
    {
        $this->assertInstantiable();

        return $this->rule_type::make($this->parameters);
    }
}
