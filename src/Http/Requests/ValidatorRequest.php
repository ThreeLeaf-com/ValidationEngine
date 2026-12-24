<?php

namespace ThreeLeaf\ValidationEngine\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;
use ThreeLeaf\ValidationEngine\Models\Validator;

/**
 * Validates a {@link Validator} request.
 *
 * This class does not authorize the request: the middleware of the route group does so for every endpoint.
 *
 * @mixin Validator
 */
#[OA\Schema(
    schema: 'ValidatorRequest',
    required: ['name'],
    properties: [
        new OA\Property(
            property: 'name',
            type: 'string',
            example: 'My Validator',
            description: 'The name of the validator',
            maxLength: 255,
        ),
        new OA\Property(
            property: 'description',
            type: 'string',
            example: 'A description of the validator',
            description: 'A brief description of the validator',
            maxLength: 255,
            nullable: true,
        ),
    ],
)]
class ValidatorRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, Rule|array|string>
     */
    public function rules(): array
    {
        $rules = [
            'name' => [
                'bail',
                'required',
                'string',
                new Utf8Text(),
                'max:255',
                'unique' => Rule::unique(Validator::TABLE_NAME),
            ],
            'description' => ['bail', 'nullable', 'string', new Utf8Text(), 'max:255'],
        ];

        /* If this is an update request (PUT or PATCH), ignore the uniqueness rules for this ID only,
         * as this object may or may not have the same name as it did before. */
        if ($this->isMethod('PUT') || $this->isMethod('PATCH')) {
            $validatorId = $this->route('validator');
            $rules['name']['unique'] = Rule::unique(Validator::TABLE_NAME)->ignore($validatorId);
        }

        return $rules;
    }
}
