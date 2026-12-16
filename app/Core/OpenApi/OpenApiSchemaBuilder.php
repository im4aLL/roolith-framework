<?php
namespace App\Core\OpenApi;

use App\Core\ApiResponseTransformer;
use App\Core\OpenApi\Attributes\ApiBody;
use App\Core\OpenApi\Attributes\ApiParam;
use App\Core\OpenApi\Attributes\ApiResponse;

/**
 * Builds OpenAPI parameter, requestBody, response, and JSON Schema structures.
 */
final class OpenApiSchemaBuilder
{
    /**
     * Merge auto-discovered path parameters with explicit ApiParam attributes.
     *
     * @param string $rawPath Original route path (may contain `{param?}`).
     * @param array<int, ApiParam> $paramAttributes Declared ApiParam attributes.
     * @return array<int, array<string, mixed>>
     */
    public function buildParameters(string $rawPath, array $paramAttributes): array
    {
        $paramsByKey = [];

        if (preg_match_all('/\{([^}]+)\}/', $rawPath, $matches) > 0) {
            foreach ($matches[1] as $rawToken) {
                $isOptional = str_ends_with($rawToken, '?');
                $name = rtrim($rawToken, '?');

                if ($name === '') {
                    continue;
                }

                $paramsByKey['path:' . $name] = [
                    'name' => $name,
                    'in' => 'path',
                    'required' => !$isOptional,
                    'schema' => ['type' => 'string'],
                ];
            }
        }

        foreach ($paramAttributes as $attr) {
            $in = strtolower(trim($attr->in));
            $name = trim($attr->name);

            if ($name === '' || $in === '') {
                continue;
            }

            $key = $in . ':' . $name;
            $existingRequired = isset($paramsByKey[$key]['required']) ? (bool) $paramsByKey[$key]['required'] : ($in === 'path');
            $required = $attr->required ?? $existingRequired;

            $schema = ['type' => $attr->type !== '' ? $attr->type : 'string'];

            if ($attr->format !== null && trim($attr->format) !== '') {
                $schema['format'] = trim($attr->format);
            }

            if ($attr->enum !== null && $attr->enum !== []) {
                $schema['enum'] = array_values($attr->enum);
            }

            $param = [
                'name' => $name,
                'in' => $in,
                'required' => $required,
                'schema' => $schema,
            ];

            if (trim($attr->description) !== '') {
                $param['description'] = trim($attr->description);
            }

            if ($attr->example !== null) {
                $param['example'] = $attr->example;
            }

            $paramsByKey[$key] = $param;
        }

        return array_values($paramsByKey);
    }

    /**
     * Build an OpenAPI Request Body Object from an ApiBody attribute.
     *
     * @param ApiBody $body Request body attribute.
     * @return array<string, mixed>
     */
    public function buildRequestBody(ApiBody $body): array
    {
        $mediaType = [
            'schema' => $this->normalizeSchema($body->schema),
        ];

        if ($body->example !== null) {
            $mediaType['example'] = $body->example;
        }

        $result = [
            'required' => $body->required,
            'content' => [
                $body->contentType => $mediaType,
            ],
        ];

        if (trim($body->description) !== '') {
            $result['description'] = trim($body->description);
        }

        return $result;
    }

    /**
     * Build OpenAPI Responses Object from ApiResponse attributes or default 200.
     *
     * @param array<int, ApiResponse> $responseAttributes Declared ApiResponse attributes.
     * @return array<int|string, array<string, mixed>>
     */
    public function buildResponses(array $responseAttributes): array
    {
        if ($responseAttributes === []) {
            return [
                '200' => ['description' => 'Success'],
            ];
        }

        $responses = [];

        foreach ($responseAttributes as $attr) {
            $statusKey = (string) $attr->status;
            $entry = [
                'description' => trim($attr->description) !== '' ? trim($attr->description) : 'Response ' . $statusKey,
            ];

            $hasContent = $attr->envelope || $attr->schema !== [] || $attr->example !== null;

            if ($hasContent) {
                $schema = $attr->envelope
                    ? $this->wrapEnvelopeSchema($attr->schema, $attr->status)
                    : $this->normalizeSchema($attr->schema);

                $mediaType = ['schema' => $schema];

                if ($attr->example !== null) {
                    $mediaType['example'] = $attr->example;
                }

                $entry['content'] = [
                    $attr->contentType => $mediaType,
                ];
            }

            $responses[$statusKey] = $entry;
        }

        return $responses;
    }

    /**
     * Wrap a payload schema in App\Core\ApiResponseTransformer {status, payload, message} shape.
     *
     * @param array<string, mixed> $payloadSchema Inner payload schema or property map.
     * @param int $statusCode HTTP status code for status enum inference.
     * @return array<string, mixed>
     */
    public function wrapEnvelopeSchema(array $payloadSchema, int $statusCode): array
    {
        $statusValue = $statusCode >= 400
            ? ApiResponseTransformer::STATUS_ERROR
            : ApiResponseTransformer::STATUS_SUCCESS;

        $normalizedPayload = $payloadSchema === []
            ? ['type' => ['object', 'null']]
            : $this->normalizeSchema($payloadSchema);

        return [
            'type' => 'object',
            'required' => ['status', 'payload', 'message'],
            'properties' => [
                'status' => [
                    'type' => 'string',
                    'enum' => [$statusValue],
                ],
                'payload' => $normalizedPayload,
                'message' => [
                    'type' => 'string',
                ],
            ],
        ];
    }

    /**
     * Normalize a schema array: pass full JSON Schemas through, wrap shorthand property maps.
     *
     * @param array<string, mixed> $schema Raw schema array.
     * @return array<string, mixed>
     */
    public function normalizeSchema(array $schema): array
    {
        if ($schema === []) {
            return ['type' => 'object'];
        }

        foreach (['type', '$ref', 'oneOf', 'anyOf', 'allOf', 'properties', 'items'] as $keyword) {
            if (array_key_exists($keyword, $schema)) {
                if ($keyword === 'properties' && !isset($schema['type'])) {
                    return array_merge(['type' => 'object'], $schema);
                }

                return $schema;
            }
        }

        return [
            'type' => 'object',
            'properties' => $schema,
        ];
    }
}
