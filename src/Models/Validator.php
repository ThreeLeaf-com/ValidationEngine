<?php

namespace ThreeLeaf\ValidationEngine\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use OpenApi\Attributes as OA;
use ThreeLeaf\ValidationEngine\Constants\ValidatorEngineConstants;
use ThreeLeaf\ValidationEngine\Enums\ActiveStatus;

/**
 * Validator model for managing named validation configurations.
 *
 * @property string             $validator_id  The unique ID of the validator
 * @property string             $name          The unique name of the validator
 * @property string|null        $description   A brief description of the validator
 * @property string|null        $context       The context of the validator (e.g., can be used to help retrieve a set of related validators)
 * @property int                $order_number  The evaluation order of the validator
 * @property ActiveStatus       $active_status Whether the validator is currently active.
 * @property-read Collection<int, Rule> $rules  The active rules of this validator, in evaluation order.
 * @property-read Collection<int, Rule> $allRules Every rule of this validator, the inactive ones included.
 *
 * @mixin Builder
 * @method static static create(array $attributes = []) Create a new model instance.
 * @method static static find(mixed $id) Find a model by its primary key.
 * @method static static query() Begin querying the model.
 */
#[OA\Schema(
    schema: 'Validator',
    required: ['validator_id', 'name', 'created_at', 'updated_at'],
    properties: [
        new OA\Property(
            property: 'validator_id',
            type: 'string',
            format: 'uuid',
            description: 'The unique ID of the validator',
            example: '3f39e1b8-2d36-49cf-a567-12345abcde67',
        ),
        new OA\Property(
            property: 'name',
            type: 'string',
            description: 'The unique name of the validator',
            example: 'StateAndTimeValidator',
        ),
        new OA\Property(
            property: 'description',
            type: 'string',
            nullable: true,
            description: 'A brief description of the validator',
            example: 'Validates state and checks time for Monday business hours',
        ),
        new OA\Property(
            property: 'context',
            type: 'string',
            nullable: true,
            description: 'The context of the validator',
            example: 'verify-customer-data',
        ),
        new OA\Property(
            property: 'order_number',
            type: 'integer',
            description: 'The evaluation order of the validator',
            example: 1,
        ),
        new OA\Property(
            property: 'active_status',
            ref: '#/components/schemas/ActiveStatus',
            description: 'The active status of the validator, indicating whether it is active or inactive.',
        ),
        new OA\Property(
            property: 'created_at',
            type: 'string',
            format: 'date-time',
            description: 'The time when the validator was created',
            example: '2026-12-23T10:35:03.000000Z',
        ),
        new OA\Property(
            property: 'updated_at',
            type: 'string',
            format: 'date-time',
            description: 'The time when the validator was last updated',
            example: '2026-12-23T10:35:03.000000Z',
        ),
    ],
)]
class Validator extends Model
{

    use HasUuids;
    use HasFactory;

    public const TABLE_NAME = ValidatorEngineConstants::TABLE_PREFIX . 'validators';

    public const PRIMARY_KEY = 'validator_id';

    protected $table = self::TABLE_NAME;

    protected $primaryKey = self::PRIMARY_KEY;

    protected $fillable = [
        'name',
        'description',
        'context',
        'order_number',
        'active_status',
    ];

    /**
     * Get the rules that the validator evaluates: the active ones, in evaluation order.
     *
     * The filter also applies to writes: <code>detach()</code> and <code>updateExistingPivot()</code> ignore an inactive
     * rule, and <code>attach()</code> and <code>sync()</code> fail for one. Use {@link self::allRules()} to manage the
     * rules.
     *
     * @return BelongsToMany<Rule>
     */
    public function rules(): BelongsToMany
    {
        return $this->allRules()->wherePivot('active_status', ActiveStatus::ACTIVE->value);
    }

    /**
     * Get every rule of the validator, the inactive ones included, in evaluation order.
     *
     * The database does not enforce unique order numbers. Rules with the same number are in the order of their IDs.
     * Call <code>reorder()</code> before <code>chunkById()</code> or <code>lazyById()</code>, which need the ID order.
     *
     * @return BelongsToMany<Rule>
     */
    public function allRules(): BelongsToMany
    {
        return $this->belongsToMany(Rule::class, ValidatorRule::TABLE_NAME, self::PRIMARY_KEY, Rule::PRIMARY_KEY)
            ->withPivot('order_number', 'active_status')
            ->orderByPivot('order_number')
            ->orderByPivot(Rule::PRIMARY_KEY);
    }
}
