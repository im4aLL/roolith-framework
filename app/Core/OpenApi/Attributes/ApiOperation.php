<?php
namespace App\Core\OpenApi\Attributes;

use Attribute;

/**
 * Declares OpenAPI operation metadata for a route handler method.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class ApiOperation
{
    /**
     * Create an operation metadata attribute.
     *
     * @param string $summary Short operation summary.
     * @param string $description Detailed operation description.
     * @param string|null $operationId Explicit operationId override.
     * @param bool $deprecated Whether the operation is deprecated.
     */
    public function __construct(
        public readonly string $summary = '',
        public readonly string $description = '',
        public readonly ?string $operationId = null,
        public readonly bool $deprecated = false
    ) {}
}
