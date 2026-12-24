<?php

namespace ThreeLeaf\ValidationEngine\Services;

use Illuminate\Container\Container;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Log;
use ReflectionMethod;
use ThreeLeaf\ValidationEngine\Models\Rule;
use ThreeLeaf\ValidationEngine\Rules\ValidationEngineRule;
use Throwable;

/** The {@link Rule} service. */
class RuleService
{

    /**
     * Validate the given data against the given rules, in the order of the array.
     *
     * An empty array accepts all data. {@link ValidatorService} refuses a validator without active rules before this.
     *
     * @param Rule[] $rules The rule set to validate the data against
     * @param array  $data  The data to validate
     *
     * @return boolean True if the data is valid, false otherwise
     */
    public function validateRules(array $rules, array $data): bool
    {
        $passes = true;
        foreach ($rules as $rule) {
            $ruleInstance = $rule->instantiateRule();
            $passes &= $ruleInstance->isValidFor($data[$rule->attribute] ?? null);

            if (!$passes) {
                break;
            }
        }

        return $passes;
    }

    /**
     * Instantiate / deserialize a Laravel {@link ValidationRule} from a {@link Rule} object.
     *
     * @param Rule $rule The rule to instantiate
     *
     * @return ValidationRule|null The instantiated {@link ValidationRule} or null, if the rule cannot be instantiated
     */
    public function compileRule(Rule $rule): ?ValidationRule
    {
        try {
            $rule->assertInstantiable();

            /* The container knows the constructor only. A class with its own make() decides itself what its names mean. */
            if ((new ReflectionMethod($rule->rule_type, 'make'))->class !== ValidationEngineRule::class) {
                return $rule->instantiateRule();
            }

            return Container::getInstance()->makeWith($rule->rule_type, $rule->rule_type::castAttributes($rule->parameters));
        } catch (Throwable $exception) {
            $parameters = json_encode($rule->parameters);
            Log::error("Error instantiating '$rule->rule_type' with parameters '$parameters':\n", $exception->getTrace());
            return null;
        }
    }
}
