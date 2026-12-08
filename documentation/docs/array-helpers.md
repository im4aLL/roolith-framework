# Array Helpers

The `Util` utility class provides handy array methods (`App\Utils\Util`). `App\Utils\_` remains as a BC alias via `class_alias` but is deprecated since PHP 8.4 which deprecates `_` as a standalone class name, so new code should use `Util`.

```php
use App\Utils\Util;

Util::only(['name' => 'hadi', 'age' => 33], 'name');

Util::only(['name' => 'hadi', 'age' => 33, 'something' => 'else'], ['name', 'something']);

Util::drop([1, 2, 3, 4, 5]);
```

## Method List

- `except`
- `chunk`
- `compact`
- `concat`
- `difference`
- `drop`
- `dropRight`
- `dropWhile`
- `filter`
- `remove`
- `findIndex`
- `indexOf`
- `join`
- `last`
- `first`
- `reverse`
- `take`
- `takeRight`
- `uniq`
- `find`
- `each`
- `contains`
- `map`
- `isMultidimensional`
- `resetKeys`
- `order`
- `orderBy`
- `orderByString`
- `random`
- `add`
- `flat`
- `dot`
- `exists`
- `get`
- `has`
- `pluck`
- `prepend`
- `query`
- `set`
- `exceptByValue`
- `compareArrays`
- `isJson`
- `toCamelCase`
- `toTitleCase`
- `countObject`
- `pascalCaseToSnakeCase`
- `arrayToObject`
- `slug`
- `isAssociativeArray`
- `isSameArray`

## Additional Signatures

```php
Util::exceptByValue(array $array, array $values): array;
Util::compareArrays(array $oldArray, array $newArray): array; // ['added', 'removed', 'unchanged', 'summary']
Util::isJson(mixed $string): bool;
Util::toCamelCase(string $text): string;
Util::toTitleCase(string $text): string;
Util::countObject(object $object): int;
Util::pascalCaseToSnakeCase(string $input): string;
Util::arrayToObject(array $array): object;
Util::slug(string $title): string;
Util::isAssociativeArray(array $array): bool;
Util::isSameArray(array $array1, array $array2): bool;
```

## Quirks

`map(array $array, callable $callback): array` behaves like `filter()`: it keeps the original value with its key when the callback returns truthy and does not transform values.
`set(array $array, string|int $key, mixed $value): mixed` with dot notation is a read: it walks the nested keys and returns the found value, ignoring `$value`. Only non-dot keys write and return the updated array.
`has(array $array, string $name): bool` returns `(bool) get()`, so falsy values (`0`, `''`, `false`, `null`, `[]`) count as missing even when the key exists.
`first(array $array): mixed` and `last(array $array): mixed` return `null` for an empty array.
