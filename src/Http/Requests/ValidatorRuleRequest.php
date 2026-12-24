<?php

namespace ThreeLeaf\ValidationEngine\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule as ValidationRule;
use OpenApi\Attributes as OA;
use ThreeLeaf\ValidationEngine\Enums\ActiveStatus;
use ThreeLeaf\ValidationEngine\Models\Rule;
use ThreeLeaf\ValidationEngine\Models\Validator;
use ThreeLeaf\ValidationEngine\Models\ValidatorRule;

/**
 * Validates a {@link ValidatorRule} request.
 *
 * This class does not authorize the request: the middleware of the route group does so for every endpoint.
 *
 * @mixin ValidatorRule
 */
#[OA\Schema(
    schema: 'ValidatorRuleRequest',
    required: ['validator_id', 'rule_id', 'order_number', 'active_status'],
    properties: [
        new OA\Property(
            property: 'validator_id',
            type: 'string',
            format: 'uuid',
            example: '3fa85f64-5717-4562-b3fc-2c963f66afa6',
            description: 'The ID of the validator',
        ),
        new OA\Property(
            property: 'rule_id',
            type: 'string',
            format: 'uuid',
            example: '6fa85f64-5717-4562-b3fc-2c963f66afa7',
            description: 'The ID of the rule',
        ),
        new OA\Property(
            property: 'order_number',
            type: 'integer',
            example: 1,
            description: 'The position of the rule in the evaluation order of the validator',
            minimum: 1,
            maximum: self::MAX_ORDER_NUMBER,
        ),
        new OA\Property(
            property: 'active_status',
            type: 'string',
            example: 'Active',
            description: 'The status of the rule, either \'Active\' or \'Inactive\'. The validator skips an inactive rule.',
        ),
    ],
)]
class ValidatorRuleRequest extends FormRequest
{
    /** @var int The largest number that the integer column of every supported database holds. */
    private const MAX_ORDER_NUMBER = 2147483647;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        /* The queries below run before the rules of the IDs refuse a wrong value, and some databases accept UUIDs only. */
        $validatorId = $this->uuidOrNull('validator_id');
        $ruleId = $this->uuidOrNull('rule_id');

        $rules = [
            'order_number' => [
                'bail',
                'required',
                'integer',
                'min:1',
                'max:' . self::MAX_ORDER_NUMBER,
                ValidationRule::unique(ValidatorRule::TABLE_NAME)
                    ->where('validator_id', $validatorId)
                    ->ignore($ruleId, 'rule_id'),
            ],
            'active_status' => [
                'bail',
                'required',
                'string',
                ValidationRule::enum(ActiveStatus::class),
            ],
        ];

        if ($this->isMethod('POST')) {
            $rules['validator_id'] = [
                'bail',
                'required',
                'uuid',
                ValidationRule::exists(Validator::TABLE_NAME, Validator::PRIMARY_KEY),
            ];
            $rules['rule_id'] = [
                'bail',
                'required',
                'uuid',
                ValidationRule::exists(Rule::TABLE_NAME, Rule::PRIMARY_KEY),
                ValidationRule::unique(ValidatorRule::TABLE_NAME)
                    ->where('validator_id', $validatorId),
            ];
        } elseif ($this->isMethod('PUT') || $this->isMethod('PATCH')) {
            $rules['validator_id'] = [
                'bail',
                'required',
                'uuid',
                ValidationRule::exists(Validator::TABLE_NAME, Validator::PRIMARY_KEY),
                ValidationRule::in([$this->route('validator_id')]),
            ];
            $rules['rule_id'] = [
                'bail',
                'required',
                'uuid',
                ValidationRule::exists(Rule::TABLE_NAME, Rule::PRIMARY_KEY),
                ValidationRule::in([$this->route('rule_id')]),
            ];
        }

        return $rules;
    }

    /**
     * Get an ID of the body for a query.
     *
     * @param string $field The name of the field.
     *
     * @return string|null The ID, or null if the value is not a UUID.
     */
    private function uuidOrNull(string $field): ?string
    {
        $value = $this->input($field);

        return Str::isUuid($value) ? $value : null;
    }

    /**
     * Returns custom validation messages for the request.
     *
     * @return array<string, string> An array of custom validation messages.
     */
    public function messages(): array
    {
        return [
            'rule_id.unique' => 'This rule is already associated with this validator.',
            'order_number.unique' => 'This order number is already in use for this validator.',
            'validator_id.in' => 'The validator ID cannot be changed.',
            'rule_id.in' => 'The rule ID cannot be changed.',
            'active_status.enum' => 'The active status must be either Active or Inactive.',
        ];
    }
}
