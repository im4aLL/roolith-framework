<?php
namespace App\Core;

use App\Core\Interfaces\ValidatorInterface;
use App\Core\Interfaces\ValidatorRulesInterface;
use InvalidArgumentException;

/**
 * Input validator mapping fields to Rules checks.
 */
class Validator implements ValidatorInterface
{
    /**
     * Collected errors keyed by field name.
     *
     * @var array<string, mixed>
     */
    protected array $errors;

    /**
     * Create an empty validator.
     */
    public function __construct()
    {
        $this->errors = [];
    }

    /**
     * Rule names that assert presence and must run even when the key is missing.
     *
     * @var array<int, string>
     */
    private const PRESENCE_RULES = ['required', 'requiredArray', 'requiredIf'];

    /**
     * Validate user input based on rules.
     *
     * @param array<string, mixed> $inputs Input data keyed by field name.
     * @param array<string, ValidatorRulesInterface> $rules Rules per field.
     * @return static Self for chaining.
     * @throws InvalidArgumentException When a rule name has no matching Rules method.
     */
    public function check(array $inputs, array $rules): static
    {
        foreach ($rules as $inputKey => $rulesInstance) {
            $ruleArray = $rulesInstance->rules();
            $isMissing = !array_key_exists($inputKey, $inputs);

            foreach ($ruleArray as $ruleItem => $ruleValue) {
                if (!method_exists(Rules::class, $ruleItem)) {
                    throw new InvalidArgumentException(
                        "Unknown validation rule '{$ruleItem}' for field '{$inputKey}'. " .
                        "Did you mean one of: required, requiredArray, email, minLength, maxLength, isArray, requiredIf, notExistsInTable, existsInTable, url, numeric?"
                    );
                }

                if ($isMissing && !in_array($ruleItem, self::PRESENCE_RULES, true)) {
                    continue;
                }

                $isValid = call_user_func([Rules::class, $ruleItem], $inputs, $inputKey, $ruleValue);

                if (!$isValid) {
                    if (is_array($ruleValue)) {
                        $this->errors[$inputKey][] = [
                            $ruleItem,
                            $ruleValue
                        ];
                    } else {
                        $this->errors[$inputKey][] = $ruleItem;
                    }
                }
            }
        }

        return $this;
    }

    /**
     * Whether validation passed with no errors.
     *
     * @return bool True when no errors were recorded.
     */
    public function success(): bool
    {
        return count($this->errors) === 0;
    }

    /**
     * Whether validation failed with at least one error.
     *
     * @return bool True when errors were recorded.
     */
    public function fails(): bool
    {
        return count($this->errors) > 0;
    }

    /**
     * Get all validation errors keyed by field name.
     *
     * @return array<string, mixed> Errors grouped by field.
     */
    public function errors(): iterable
    {
        return $this->errors;
    }
}
