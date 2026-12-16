<?php
namespace App\Core\OpenApi\Attributes;

use Attribute;

/**
 * Excludes a controller or route method from generated OpenAPI documentation.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final class ApiIgnore
{
}
