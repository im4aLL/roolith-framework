<?php
namespace App\Core\OpenApi\Attributes;

use Attribute;

/**
 * Declares an OpenAPI security requirement on a controller or route method.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class ApiSecurity
{
    /**
     * Create a security requirement attribute.
     *
     * @param string $scheme Security scheme name (use 'none' to clear security).
     * @param array<int, string> $scopes Optional OAuth2/OIDC scopes.
     */
    public function __construct(
        public readonly string $scheme,
        public readonly array $scopes = []
    ) {}
}
