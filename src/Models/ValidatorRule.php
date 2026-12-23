<?php

namespace ThreeLeaf\ValidationEngine\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OpenApi\Attributes as OA;
use ThreeLeaf\ValidationEngine\Constants\ValidatorEngineConstants;
use ThreeLeaf\ValidationEngine\Enums\ActiveStatus;
use ThreeLeaf\ValidationEngine\Traits\HasCompositeKey;

/**
 * ValidatorRule model that represents the relationship between Validators and Rules.
 *
 * @property string                    $validator_id        The unique ID of the {@link Validator}
 * @property string                    $rule_id             The unique ID of the {@link Rule}
 * @property int                       $order_number        The order in which the rule should be applied
 * @property ActiveStatus              $active_status       Whether the rule is currently active in the validator
 * @property-read BelongsTo<Validator> $validator           The validator that owns this relationship.
 * @property-read BelongsTo<Rule>      $rule                The rule that belongs to this relationship.
 *
 * @mixin Builder
 * @method static static create(array $attributes = []) Create a new model instance.
 * @method static static find(mixed $id) Find a model by its primary key.
 * @method static static query() Begin querying the model.
 */
#[OA\Schema(
    schema: 'ValidatorRule',
    required: ['validator_id', 'rule_id', 'order_number', 'active_status', 'created_at', 'updated_at'],
    properties: [
        new OA\Property(
            property: 'validator_id',
            type: 'string',
            format: 'uuid',
            description: 'The unique ID of the validator associated with this rule.',
            example: '123e4567-e89b-12d3-a456-426614174000',
        ),
        new OA\Property(
            property: 'rule_id',
            type: 'string',
            format: 'uuid',
            description: 'The unique ID of the rule associated with this validator.',
            example: '456e7890-e89b-12d3-a456-426614174001',
        ),
        new OA\Property(
            property: 'order_number',
            type: 'integer',
            description: 'The position of the rule in the evaluation order. Rules with the same number run in the order of their IDs.',
            example: 1,
        ),
        new OA\Property(
            property: 'active_status',
            ref: '#/components/schemas/ActiveStatus',
            description: 'Whether the validator evaluates the rule. An inactive rule is skipped.',
        ),
        new OA\Property(
            property: 'created_at',
            type: 'string',
            format: 'date-time',
            description: 'The time when the association was created',
            example: '2026-12-23T10:35:03.000000Z',
        ),
        new OA\Property(
            property: 'updated_at',
            type: 'string',
            format: 'date-time',
            description: 'The time when the association was last updated',
            example: '2026-12-23T10:35:03.000000Z',
        ),
    ],
)]
class ValidatorRule extends Model
{
    use HasCompositeKey;
    use HasFactory;

    public const TABLE_NAME = ValidatorEngineConstants::TABLE_PREFIX . 'validator_rules';

    protected $table = self::TABLE_NAME;

    /** @var bool False, because the table has no generated ID. Otherwise Eloquent adds an <code>id</code> to a new model. */
    public $incrementing = false;

    /** @var string[] composite primary key. */
    protected array $primaryKeys = ['validator_id', 'rule_id'];

    protected $fillable = [
        'validator_id',
        'rule_id',
        'order_number',
        'active_status',
    ];

    /**
     * Get the validator that owns this relationship.
     *
     * @return BelongsTo<Validator>
     */
    public function validator(): BelongsTo
    {
        return $this->belongsTo(Validator::class, Validator::PRIMARY_KEY, Validator::PRIMARY_KEY);
    }

    /**
     * Get the rule that belongs to this relationship.
     *
     * @return BelongsTo<Rule>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(Rule::class, Rule::PRIMARY_KEY, Rule::PRIMARY_KEY);
    }
}
