<?php
namespace App\Core\OpenApi\Attributes;

use Attribute;

/**
 * Declares an OpenAPI path, query, header, or cookie parameter.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class ApiParam
{
    /**
     * Create a parameter attribute.
     *
     * @param string $name Parameter name.
     * @param string $in Location: path, query, header, or cookie.
     * @param string $type JSON Schema primitive type.
     * @param bool|null $required Whether required (defaults to true for path params, false otherwise).
     * @param string $description Optional parameter description.
     * @param mixed $example Optional example value.
     * @param array<int, scalar>|null $enum Optional allowed values.
     * @param string|null $format Optional JSON Schema format (e.g. uuid, date-time, email).
     */
    public function __construct(
        public readonly string $name,
        public readonly string $in = 'query',
        public readonly string $type = 'string',
        public readonly ?bool $required = null,
        public readonly string $description = '',
        public readonly mixed $example = null,
        public readonly ?array $enum = null,
        public readonly ?string $format = null
    ) {}
}
