<?php
namespace App\Core;

use App\Core\Interfaces\ValidatorRulesInterface;
use InvalidArgumentException;

/**
 * Fluent builder for Validator rule maps.
 */
class ValidatorRules implements ValidatorRulesInterface
{
    /**
     * Recorded rules keyed by Rules method name.
     *
     * @var array<string, mixed>
     */
    protected array $rules;

    /**
     * Create an empty rule set.
     */
    public function __construct()
    {
        $this->rules = [];
    }

    /**
     * Get the recorded rule map.
     *
     * @return array<string, mixed> Rule name to rule value map.
     */
    public function rules(): array
    {
        return $this->rules;
    }

    /**
     * @inheritDoc
     */
    public function isRequired(): static
    {
        $this->rules['required'] = true;

        return $this;
    }

    /**
     * Is required array.
     *
     * @param array<int, string|int> $fields Required sub-field names.
     * @return static Self for chaining.
     */
    public function isRequiredArray(array $fields = []): static
    {
        $this->rules['requiredArray'] = $fields;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function isEmail(): static
    {
        $this->rules['email'] = true;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function minLength(int $length): static
    {
        $this->rules['minLength'] = $length;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function maxLength(int $length): static
    {
        $this->rules['maxLength'] = $length;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function isArray(): static
    {
        $this->rules['isArray'] = true;

        return $this;
    }

    /**
     * Mark a field required when another field meets a condition.
     *
     * @param string|array<int, mixed> $condition Condition string or 3-tuple struct.
     * @return static Self for chaining.
     */
    public function isRequiredIf(string|array $condition): static
    {
        if (is_array($condition)) {
            $this->rules['requiredIf'] = array_values($condition);

            return $this;
        }

        $this->rules['requiredIf'] = explode(':', $condition, 3);

        return $this;
    }

    /**
     * Value must not exist in the supplied model table.
     *
     * @param string|object $condition Model class name or instance for Rules::notExistsInTable().
     * @return static Self for chaining.
     */
    public function notExists(string|object $condition): static
    {
        $this->rules['notExistsInTable'] = $condition;

        return $this;
    }

    /**
     * Value must exist in the supplied model table.
     *
     * @param string|object $condition Model class name or instance for Rules::existsInTable().
     * @param string $localKey Column/field to match (for example id).
     * @return static Self for chaining.
     */
    public function exists(string|object $condition, string $localKey = 'id'): static
    {
        $this->rules['existsInTable'] = [
            'condition' => $condition,
            'localKey' => $localKey,
        ];

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function isUrl(): static
    {
        $this->rules['url'] = true;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function isNumeric(): static
    {
        $this->rules['numeric'] = true;

        return $this;
    }

    /**
     * @inheritDoc
     *
     * @throws InvalidArgumentException When no allowed values are supplied.
     */
    public function isEnum(mixed ...$values): static
    {
        $allowed = count($values) === 1 && is_array($values[0])
            ? array_values($values[0])
            : array_values($values);

        if (count($allowed) === 0) {
            throw new InvalidArgumentException('isEnum requires at least one allowed value.');
        }

        $this->rules['isEnum'] = $allowed;

        return $this;
    }
}
