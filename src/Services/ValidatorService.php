<?php

namespace ThreeLeaf\ValidationEngine\Services;

use Illuminate\Support\Str;
use ThreeLeaf\ValidationEngine\Enums\ActiveStatus;
use ThreeLeaf\ValidationEngine\Models\Validator;

/** The {@link Validator} service. */
class ValidatorService
{
    public function __construct(
        private readonly RuleService $ruleService,
    )
    {
    }

    /**
     * Runs the active rules of a {@link Validator} against the provided data.
     *
     * A validator without active rules accepts nothing. Otherwise, to switch off its last rule would accept all data.
     *
     * @param Validator $validator The {@link Validator}
     * @param array     $data      The data to validate
     *
     * @return bool true, if the validator has an active rule and the data is valid
     */
    public function runValidator(Validator $validator, array $data): bool
    {
        $rules = $validator->rules()->get();

        return $rules->isNotEmpty() && $this->ruleService->validateRules($rules->all(), $data);
    }

    /**
     * Runs a {@link Validator} against the provided data.
     *
     * @param string $validator_id The {@link Validator::$validator_id} or {@link Validator::name}
     * @param array  $data         The data to validate
     *
     * @return bool true, if the data is valid
     */
    public function runValidatorById(string $validator_id, array $data): bool
    {
        $validator = $this->findActive($validator_id);

        return $validator && $this->runValidator($validator, $data);
    }

    /**
     * Find an active validator by its ID, or else by its name.
     *
     * PostgreSQL raises an error when it compares a UUID column with other text, so a name must not reach that column.
     *
     * @param string $idOrName The ID or the name.
     *
     * @return Validator|null The validator, or null if none is active.
     */
    private function findActive(string $idOrName): ?Validator
    {
        $active = Validator::where('active_status', ActiveStatus::ACTIVE);
        $validator = Str::isUuid($idOrName) ? (clone $active)->where(Validator::PRIMARY_KEY, $idOrName)->first() : null;

        return $validator ?? $active->where('name', $idOrName)->first();
    }
}
