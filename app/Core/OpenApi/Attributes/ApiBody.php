<?php
namespace App\Core\OpenApi\Attributes;

use Attribute;

/**
 * Declares an OpenAPI requestBody definition for a route handler method.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class ApiBody
{
    /**
     * Create a request body attribute.
     *
     * @param array<string, mixed> $schema JSON Schema or property map for the request body.
     * @param string $description Optional request body description.
     * @param bool $required Whether the request body is required.
     * @param string $contentType Media type (default application/json).
     * @param mixed $example Optional example payload.
     */
    public function __construct(
        public readonly array $schema = [],
        public readonly string $description = '',
        public readonly bool $required = true,
        public readonly string $contentType = 'application/json',
        public readonly mixed $example = null
    ) {}
}
