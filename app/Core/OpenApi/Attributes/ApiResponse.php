<?php
namespace App\Core\OpenApi\Attributes;

use Attribute;

/**
 * Declares an OpenAPI response entry for a route handler method.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class ApiResponse
{
    /**
     * Create a response attribute.
     *
     * @param int $status HTTP status code.
     * @param string $description Response description.
     * @param array<string, mixed> $schema Payload JSON Schema or property map.
     * @param bool $envelope Wrap schema in App\Core\ApiResponseTransformer {status, payload, message} envelope.
     * @param string $contentType Media type (default application/json).
     * @param mixed $example Optional example payload.
     */
    public function __construct(
        public readonly int $status = 200,
        public readonly string $description = 'Success',
        public readonly array $schema = [],
        public readonly bool $envelope = false,
        public readonly string $contentType = 'application/json',
        public readonly mixed $example = null
    ) {}
}
