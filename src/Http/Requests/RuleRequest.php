<?php

namespace ThreeLeaf\ValidationEngine\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use ThreeLeaf\ValidationEngine\Casts\ParametersCast;
use ThreeLeaf\ValidationEngine\Http\RawJsonBody;
use ThreeLeaf\ValidationEngine\Models\Rule;
use Throwable;

/**
 * Validates a {@link Rule} request.
 *
 * This class does not authorize the request: the middleware of the route group does so for every endpoint.
 *
 * @mixin Rule
 */
#[OA\Schema(
    schema: 'RuleRequest',
    required: ['attribute', 'rule_type'],
    properties: [
        new OA\Property(property: 'attribute', type: 'string', description: 'The attribute being validated'),
        new OA\Property(
            property: 'rule_type',
            type: 'string',
            description: 'The fully qualified name of a concrete class that extends ValidationEngineRule',
            example: 'ThreeLeaf\\ValidationEngine\\Rules\\EnumRule',
        ),
        new OA\Property(
            property: 'parameters',
            type: 'object',
            nullable: true,
            description: 'The constructor arguments of the rule class, by parameter name. A missing or null value means an empty object, so each argument needs a default value.',
            example: [
                'enumClass' => 'ThreeLeaf\\ValidationEngine\\Enums\\DayOfWeek',
                'allowedValues' => ['Monday', 'Wednesday', 'Friday'],
            ],
            additionalProperties: true,
        ),
    ],
)]
class RuleRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array|string>
     */
    public function rules(): array
    {
        return [
            'attribute' => [
                'bail',
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (!mb_check_encoding($value, 'UTF-8')) {
                        $fail('The attribute must be valid UTF-8 text.');
                    }
                },
                'max:255',
            ],
            'rule_type' => [
                'bail',
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (!Rule::isRuleClass($value)) {
                        $fail('The rule type must be the name of a concrete class that extends ValidationEngineRule.');
                    }
                },
            ],
            'parameters' => [
                'bail',
                'array',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $hasFile = false;
                    array_walk_recursive($value, function (mixed $item) use (&$hasFile): void {
                        $hasFile = $hasFile || is_object($item);
                    });

                    if ($hasFile) {
                        $fail('The parameters must not contain a file.');
                    } elseif (!ParametersCast::isNamed($value)) {
                        $fail('The parameters must be a JSON object.');
                    } elseif (json_encode($value) === false) {
                        $fail('The parameters contain a value that JSON cannot express.');
                    }
                },
            ],
        ];
    }

    /**
     * Get the custom messages for validation errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'parameters.array' => 'The parameters must be a JSON object.',
        ];
    }

    /**
     * Get the checks that run after the validation rules.
     *
     * The rule is instantiated once, so that the API does not store a rule that cannot be evaluated.
     *
     * @return array<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['rule_type', 'parameters'])) {
                    return;
                }

                $ruleType = $this->input('rule_type');
                $parameters = $this->input('parameters');

                try {
                    $unknown = $ruleType::unknownAttributes($parameters);
                    if ($unknown !== []) {
                        throw new InvalidArgumentException('Unknown parameters: ' . implode(', ', $unknown) . '.');
                    }

                    $ruleType::make($parameters);
                } catch (InvalidArgumentException $exception) {
                    $validator->errors()->add('parameters', $exception->getMessage());
                } catch (Throwable) {
                    $validator->errors()->add('parameters', 'The parameters do not match the constructor of the rule type.');
                }
            },
        ];
    }

    /**
     * Take the parameters as the client wrote them, and treat missing and null parameters as an empty object.
     *
     * The input middleware of Laravel changes text inside the parameters, and with it what a rule accepts.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['parameters' => RawJsonBody::restore($this, $this->input())['parameters'] ?? []]);
    }
}
