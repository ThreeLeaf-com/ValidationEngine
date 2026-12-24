<?php

namespace ThreeLeaf\ValidationEngine\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response as HttpCodes;
use ThreeLeaf\ValidationEngine\Http\Controllers\Controller;
use ThreeLeaf\ValidationEngine\Http\RawJsonBody;
use ThreeLeaf\ValidationEngine\Http\Requests\Utf8Text;
use ThreeLeaf\ValidationEngine\Http\Requests\ValidatorRequest;
use ThreeLeaf\ValidationEngine\Models\Validator;
use ThreeLeaf\ValidationEngine\Services\ValidatorService;
use Throwable;

/**
 * Controller for {@link Validator} REST APIs.
 *
 * Handles CRUD operations for the Validator model.
 */
#[OA\Tag(
    name: 'ValidationEngine/Validators',
    description: 'API endpoints for managing validation validators. Off by default. The application that turns the API on names its middleware, which can answer every request with 401 or 403.',
)]
class ValidatorController extends Controller
{
    public function __construct(
        private readonly ValidatorService $validatorService,
    )
    {
    }

    /**
     * Display a listing of the validators.
     *
     * @return JsonResponse
     */
    #[OA\Get(
        path: '/api/validators',
        summary: 'List all validators',
        tags: ['ValidationEngine/Validators'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Success',
                content: new OA\JsonContent(
                    type: 'array',
                    items: new OA\Items(ref: '#/components/schemas/Validator'),
                ),
            ),
        ],
    )]
    public function index(): JsonResponse
    {
        return response()->json(Validator::all());
    }

    /**
     * Store a newly created validator in the database.
     *
     * @param ValidatorRequest $request
     *
     * @return JsonResponse
     */
    #[OA\Post(
        path: '/api/validators',
        summary: 'Create a new validator',
        tags: ['ValidationEngine/Validators'],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'Validator data',
            content: new OA\JsonContent(ref: '#/components/schemas/ValidatorRequest'),
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Validator created',
                content: new OA\JsonContent(ref: '#/components/schemas/Validator'),
            ),
            new OA\Response(response: 422, description: 'Validation Error'),
        ],
    )]
    public function store(ValidatorRequest $request): JsonResponse
    {
        $validator = Validator::create($request->validated());

        return response()->json($validator, HttpCodes::HTTP_CREATED);
    }

    /**
     * Display the specified validator.
     *
     * @param Validator $validator
     *
     * @return JsonResponse
     */
    #[OA\Get(
        path: '/api/validators/{validator_id}',
        summary: 'Get a validator by ID',
        tags: ['ValidationEngine/Validators'],
        parameters: [
            new OA\Parameter(
                name: 'validator_id',
                in: 'path',
                required: true,
                description: 'The validator ID',
                schema: new OA\Schema(type: 'string'),
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Success',
                content: new OA\JsonContent(ref: '#/components/schemas/Validator'),
            ),
            new OA\Response(response: 404, description: 'Not found'),
        ],
    )]
    public function show(Validator $validator): JsonResponse
    {
        return response()->json($validator);
    }

    /**
     * Update the specified validator in the database.
     *
     * @param ValidatorRequest $request
     * @param Validator        $validator
     *
     * @return JsonResponse
     */
    #[OA\Put(
        path: '/api/validators/{validator_id}',
        summary: 'Update an existing validator',
        tags: ['ValidationEngine/Validators'],
        parameters: [
            new OA\Parameter(
                name: 'validator_id',
                in: 'path',
                required: true,
                description: 'The validator ID',
                schema: new OA\Schema(type: 'string'),
            ),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'Validator data',
            content: new OA\JsonContent(ref: '#/components/schemas/ValidatorRequest'),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Success',
                content: new OA\JsonContent(ref: '#/components/schemas/Validator'),
            ),
            new OA\Response(response: 404, description: 'Not found'),
            new OA\Response(response: 422, description: 'Validation Error'),
        ],
    )]
    #[OA\Patch(
        path: '/api/validators/{validator_id}',
        summary: 'Update an existing validator',
        description: 'Same as PUT: the request body must contain every required field.',
        tags: ['ValidationEngine/Validators'],
        parameters: [
            new OA\Parameter(
                name: 'validator_id',
                in: 'path',
                required: true,
                description: 'The validator ID',
                schema: new OA\Schema(type: 'string'),
            ),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'Validator data',
            content: new OA\JsonContent(ref: '#/components/schemas/ValidatorRequest'),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Success',
                content: new OA\JsonContent(ref: '#/components/schemas/Validator'),
            ),
            new OA\Response(response: 404, description: 'Not found'),
            new OA\Response(response: 422, description: 'Validation Error'),
        ],
    )]
    public function update(ValidatorRequest $request, Validator $validator): JsonResponse
    {
        $validator->update($request->validated());

        return response()->json($validator);
    }

    /**
     * Remove the specified validator from the database.
     *
     * @param Validator $validator
     *
     * @return JsonResponse
     */
    #[OA\Delete(
        path: '/api/validators/{validator_id}',
        summary: 'Delete a validator',
        tags: ['ValidationEngine/Validators'],
        parameters: [
            new OA\Parameter(
                name: 'validator_id',
                in: 'path',
                required: true,
                description: 'The validator ID',
                schema: new OA\Schema(type: 'string'),
            ),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Success'),
            new OA\Response(response: 404, description: 'Not found'),
        ],
    )]
    public function destroy(Validator $validator): JsonResponse
    {
        $validator->delete();

        return response()->json(null, HttpCodes::HTTP_NO_CONTENT);
    }

    /**
     * Validate data against a specific validator.
     *
     * @param Request $request
     *
     * @return JsonResponse
     */
    #[OA\Post(
        path: '/api/validators/validate',
        summary: 'Validate data against a specific validator',
        description: 'Runs the active rules of the given validator against the input data, in the order of their order_number. An inactive rule is skipped.',
        tags: ['ValidationEngine/Validators'],
        parameters: [
            new OA\Parameter(
                name: 'validator_id',
                in: 'query',
                description: 'Validator ID or name',
                required: true,
                schema: new OA\Schema(type: 'string'),
            ),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                type: 'object',
                example: ['key' => 'value'],
                description: 'Data to be validated.',
            ),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Validation successful',
                content: new OA\JsonContent(type: 'object', example: ['success' => true]),
            ),
            new OA\Response(
                response: 422,
                description: 'The data is not valid, no active validator matches, or the validator has no active rule',
                content: new OA\JsonContent(type: 'object', example: ['success' => false]),
            ),
            new OA\Response(
                response: 500,
                description: 'The validation raised an error',
                content: new OA\JsonContent(
                    type: 'object',
                    example: ['success' => false, 'error' => 'Internal Server Error'],
                ),
            ),
        ],
    )]
    public function doValidation(Request $request): JsonResponse
    {
        $validator_id = $request->input('validator_id');
        $data = RawJsonBody::restore($request, $request->all());

        /* No validator has a name that a database cannot hold, and a search for one can raise an error or find another name. */
        $isName = is_int($validator_id) || (is_string($validator_id) && Utf8Text::isStorable($validator_id));
        if (!$isName) {
            return response()->json(['success' => false], HttpCodes::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $isValid = $this->validatorService->runValidatorById((string)$validator_id, $data);
            if ($isValid) {
                return response()->json(['success' => true], HttpCodes::HTTP_OK);
            } else {
                return response()->json(['success' => false], HttpCodes::HTTP_UNPROCESSABLE_ENTITY);
            }
        } catch (Throwable $exception) {
            Log::error("Validation failed: {$exception->getMessage()}");
            return response()->json(['success' => false, 'error' => 'Internal Server Error'], HttpCodes::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
