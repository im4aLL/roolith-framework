<?php
namespace Tests\Support;

use App\Core\OpenApi\Attributes\ApiBody;
use App\Core\OpenApi\Attributes\ApiIgnore;
use App\Core\OpenApi\Attributes\ApiOperation;
use App\Core\OpenApi\Attributes\ApiParam;
use App\Core\OpenApi\Attributes\ApiResponse;
use App\Core\OpenApi\Attributes\ApiSecurity;
use App\Core\OpenApi\Attributes\ApiTag;

/**
 * Fixture controller for OpenAPI attribute extraction tests.
 */
#[ApiTag(name: 'Users', description: 'User management endpoints')]
final class OpenApiFixtureController
{
    /**
     * List users with pagination.
     *
     * @return array<string, mixed>
     */
    #[ApiOperation(summary: 'List users', description: 'Returns a paginated list of users.', operationId: 'listUsers')]
    #[ApiParam(name: 'page', in: 'query', type: 'integer', required: false, description: 'Page number', example: 1)]
    #[ApiParam(name: 'status', in: 'query', type: 'string', enum: ['active', 'inactive'])]
    #[ApiResponse(status: 200, description: 'Paginated users', schema: ['type' => 'array', 'items' => ['type' => 'object']], envelope: true)]
    public function index(): array
    {
        return [];
    }

    /**
     * Show a single user by id.
     *
     * @return array<string, mixed>
     */
    #[ApiOperation(summary: 'Get user', deprecated: true)]
    #[ApiParam(name: 'id', in: 'path', type: 'integer', description: 'User ID', example: 42)]
    #[ApiSecurity(scheme: 'bearerAuth')]
    #[ApiResponse(status: 200, description: 'User found', schema: ['id' => ['type' => 'integer'], 'email' => ['type' => 'string']], envelope: true)]
    #[ApiResponse(status: 404, description: 'User not found', envelope: true)]
    public function show(): array
    {
        return [];
    }

    /**
     * Create a new user.
     *
     * @return array<string, mixed>
     */
    #[ApiOperation(summary: 'Create user')]
    #[ApiBody(
        schema: [
            'email' => ['type' => 'string', 'format' => 'email'],
            'name' => ['type' => 'string'],
        ],
        description: 'New user payload',
        required: true
    )]
    #[ApiResponse(status: 201, description: 'Created', schema: ['id' => ['type' => 'integer']])]
    public function store(): array
    {
        return [];
    }

    /**
     * Public health endpoint overriding middleware security.
     *
     * @return array<string, mixed>
     */
    #[ApiSecurity(scheme: 'none')]
    #[ApiResponse(status: 200, description: 'Healthy')]
    public function publicHealth(): array
    {
        return ['ok' => true];
    }

    /**
     * Ignored internal endpoint.
     *
     * @return array<string, mixed>
     */
    #[ApiIgnore]
    public function internalOnly(): array
    {
        return [];
    }
}
