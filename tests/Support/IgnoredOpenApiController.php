<?php
namespace Tests\Support;

use App\Core\OpenApi\Attributes\ApiIgnore;

/**
 * Controller-level ignored fixture for OpenAPI tests.
 */
#[ApiIgnore]
final class IgnoredOpenApiController
{
    /**
     * Secret endpoint that must never appear in OpenAPI output.
     *
     * @return string
     */
    public function secret(): string
    {
        return 'secret';
    }
}
