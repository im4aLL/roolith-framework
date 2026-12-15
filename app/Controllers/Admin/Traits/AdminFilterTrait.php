<?php

namespace App\Controllers\Admin\Traits;

use App\Core\Request;

trait AdminFilterTrait
{
    /**
     * Build list filter state from `filter[...]` query input.
     *
     * @return array{
     *     selectArray: array<string, mixed>,
     *     filterUrlString: string|null,
     *     filterInput: array<string, string>|null,
     *     whereConditions: array<int, string>
     * }
     */
    public function filterData(): array
    {
        $filterInput = $this->normalizedFilterInput();
        $whereConditions = [];

        foreach ($filterInput ?? [] as $key => $value) {
            $whereConditions[] = $key === 'title'
                ? "$key LIKE '%$value%'"
                : "$key = '$value'";
        }

        $selectArray = [
            'field' => ['id'],
        ];

        if (count($whereConditions) === 0) {
            return [
                'selectArray' => $selectArray,
                'filterUrlString' => null,
                'filterInput' => null,
                'whereConditions' => [],
            ];
        }

        $selectArray['condition'] = 'WHERE ' . implode(' AND ', $whereConditions);

        return [
            'selectArray' => $selectArray,
            'filterUrlString' => generateFilterUrlString($filterInput),
            'filterInput' => $filterInput,
            'whereConditions' => $whereConditions,
        ];
    }

    /**
     * Keep submitted filter values, dropping empties and non-scalars.
     *
     * @return array<string, string>|null Null when nothing usable was submitted.
     */
    private function normalizedFilterInput(): ?array
    {
        $input = Request::input('filter');

        if (!is_array($input)) {
            return null;
        }

        $normalized = [];

        foreach ($input as $key => $value) {
            if (!is_string($key) || !is_scalar($value)) {
                continue;
            }

            $value = trim((string) $value);

            if ($value === '') {
                continue;
            }

            $normalized[$key] = $value;
        }

        return count($normalized) > 0 ? $normalized : null;
    }
}
