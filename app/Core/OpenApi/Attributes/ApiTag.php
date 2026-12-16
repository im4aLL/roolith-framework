<?php
namespace App\Core\OpenApi\Attributes;

use Attribute;

/**
 * Assigns an OpenAPI tag to a controller or route method.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class ApiTag
{
    /**
     * Create a tag attribute.
     *
     * @param string $name Tag name.
     * @param string $description Optional tag description.
     */
    public function __construct(
        public readonly string $name,
        public readonly string $description = ''
    ) {}
}
