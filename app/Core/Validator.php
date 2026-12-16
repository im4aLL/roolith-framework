<?php
namespace App\Core;

use App\Core\Interfaces\ValidatorInterface;
use App\Core\Interfaces\ValidatorRulesInterface;
use App\Utils\Util;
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
                        "Did you mean one of: required, requiredArray, email, minLength, maxLength, isArray, requiredIf, notExistsInTable, existsInTable, url, numeric, isEnum?"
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

    /**
     * Convert validator errors into a human-readable string.
     *
     * @param array<string, mixed> $errors Validator errors keyed by field name.
     * @param string $separator Separator between error messages.
     * @return string Formatted error messages joined by separator.
     */
    public static function errorsToString(array $errors, string $separator = '<br>'): string
    {
        $messages = [];

        foreach ($errors as $field => $fieldErrors) {
            $fieldLabel = Util::toTitleCase((string) $field);
            $rules = is_array($fieldErrors) ? $fieldErrors : [$fieldErrors];

            foreach ($rules as $error) {
                if (is_array($error)) {
                    $rule = (string) ($error[0] ?? '');
                    $ruleValue = $error[1] ?? null;
                } else {
                    $rule = (string) $error;
                    $ruleValue = null;
                }

                $messages[] = self::formatErrorMessage($fieldLabel, $rule, $ruleValue);
            }
        }

        return implode($separator, $messages);
    }

    /**
     * Format a single validator rule failure into a human-readable message.
     *
     * @param string $fieldLabel Human-readable field name.
     * @param string $rule Failing validation rule name.
     * @param mixed $ruleValue Optional rule configuration value.
     * @return string Formatted error message.
     */
    private static function formatErrorMessage(string $fieldLabel, string $rule, mixed $ruleValue = null): string
    {
        return match ($rule) {
            'required' => "{$fieldLabel} is required.",
            'email' => "{$fieldLabel} must be a valid email address.",
            'minLength' => "{$fieldLabel} is too short.",
            'maxLength' => "{$fieldLabel} is too long.",
            'isArray' => "{$fieldLabel} must be an array.",
            'url' => "{$fieldLabel} must be a valid URL.",
            'numeric' => "{$fieldLabel} must be numeric.",
            'isEnum' => is_array($ruleValue) && count($ruleValue) > 0
                ? "{$fieldLabel} must be one of: " . implode(', ', array_map(
                    fn (mixed $allowed): string => is_scalar($allowed) ? (string) $allowed : '',
                    $ruleValue
                )) . '.'
                : "{$fieldLabel} is invalid.",
            'notExistsInTable' => "{$fieldLabel} already exists.",
            'existsInTable' => "{$fieldLabel} does not exist.",
            'requiredArray' => is_array($ruleValue) && count($ruleValue) > 0
                ? "{$fieldLabel} must include: " . implode(', ', array_map(fn (mixed $subField): string => Util::toTitleCase((string) $subField), $ruleValue)) . '.'
                : "{$fieldLabel} is required.",
            'requiredIf' => self::formatRequiredIfErrorMessage($fieldLabel, $ruleValue),
            default => $rule !== '' ? "{$fieldLabel} is invalid ({$rule})." : "{$fieldLabel} is invalid.",
        };
    }

    /**
     * Format a requiredIf validation error message.
     *
     * @param string $fieldLabel Human-readable field name.
     * @param mixed $ruleValue Condition tuple [field, operator, value].
     * @return string Formatted error message.
     */
    private static function formatRequiredIfErrorMessage(string $fieldLabel, mixed $ruleValue): string
    {
        if (!is_array($ruleValue) || count($ruleValue) !== 3) {
            return "{$fieldLabel} is required.";
        }

        [$otherField, $operator, $expectedValue] = $ruleValue;
        $otherLabel = Util::toTitleCase((string) $otherField);
        $operatorText = match ((string) $operator) {
            'equals' => 'equals',
            'less_than' => 'is less than',
            'less_than_equals_to' => 'is less than or equal to',
            'greater_than' => 'is greater than',
            'greater_than_equals_to' => 'is greater than or equal to',
            default => str_replace('_', ' ', (string) $operator),
        };
        $expectedText = is_scalar($expectedValue) ? (string) $expectedValue : '';

        return "{$fieldLabel} is required when {$otherLabel} {$operatorText} {$expectedText}.";
    }
}
