<?php
namespace App\Core\OpenApi;

use App\Core\OpenApi\Attributes\ApiBody;
use App\Core\OpenApi\Attributes\ApiIgnore;
use App\Core\OpenApi\Attributes\ApiOperation;
use App\Core\OpenApi\Attributes\ApiParam;
use App\Core\OpenApi\Attributes\ApiResponse;
use App\Core\OpenApi\Attributes\ApiSecurity;
use App\Core\OpenApi\Attributes\ApiTag;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;

/**
 * Inspects route handlers via reflection to extract OpenAPI attributes.
 */
final class RouteAttributeReader
{
    /**
     * Read OpenAPI attribute metadata for a route's execute handler.
     *
     * @param mixed $handler Route handler (Class@method, [Class, method], [obj, method], or Closure).
     * @return array{
     *     class: string|null,
     *     shortClass: string|null,
     *     method: string|null,
     *     ignored: bool,
     *     tags: array<int, ApiTag>,
     *     operation: ApiOperation|null,
     *     params: array<int, ApiParam>,
     *     body: ApiBody|null,
     *     responses: array<int, ApiResponse>,
     *     security: array<int, ApiSecurity>
     * }
     */
    public function read(mixed $handler): array
    {
        $empty = [
            'class' => null,
            'shortClass' => null,
            'method' => null,
            'ignored' => false,
            'tags' => [],
            'operation' => null,
            'params' => [],
            'body' => null,
            'responses' => [],
            'security' => [],
        ];

        $resolved = $this->resolveControllerTarget($handler);

        if ($resolved === null) {
            return $empty;
        }

        [$className, $methodName] = $resolved;

        try {
            if (!class_exists($className)) {
                return $empty;
            }

            $classRef = new ReflectionClass($className);
        } catch (ReflectionException) {
            return $empty;
        }

        $shortClass = $classRef->getShortName();

        if ($classRef->getAttributes(ApiIgnore::class) !== []) {
            $empty['class'] = $className;
            $empty['shortClass'] = $shortClass;
            $empty['method'] = $methodName;
            $empty['ignored'] = true;

            return $empty;
        }

        $classTags = $this->instantiateAttributes($classRef, ApiTag::class);
        $classSecurity = $this->instantiateAttributes($classRef, ApiSecurity::class);

        if (!$classRef->hasMethod($methodName)) {
            return array_merge($empty, [
                'class' => $className,
                'shortClass' => $shortClass,
                'method' => $methodName,
                'tags' => $classTags,
                'security' => $classSecurity,
            ]);
        }

        try {
            $methodRef = $classRef->getMethod($methodName);
        } catch (ReflectionException) {
            return $empty;
        }

        if ($methodRef->getAttributes(ApiIgnore::class) !== []) {
            $empty['class'] = $className;
            $empty['shortClass'] = $shortClass;
            $empty['method'] = $methodName;
            $empty['ignored'] = true;

            return $empty;
        }

        $methodTags = $this->instantiateAttributes($methodRef, ApiTag::class);
        $methodSecurity = $this->instantiateAttributes($methodRef, ApiSecurity::class);
        $operations = $this->instantiateAttributes($methodRef, ApiOperation::class);
        $bodies = $this->instantiateAttributes($methodRef, ApiBody::class);

        return [
            'class' => $className,
            'shortClass' => $shortClass,
            'method' => $methodName,
            'ignored' => false,
            'tags' => array_merge($classTags, $methodTags),
            'operation' => $operations[0] ?? null,
            'params' => $this->instantiateAttributes($methodRef, ApiParam::class),
            'body' => $bodies[0] ?? null,
            'responses' => $this->instantiateAttributes($methodRef, ApiResponse::class),
            'security' => array_merge($classSecurity, $methodSecurity),
        ];
    }

    /**
     * Resolve a handler value to a [className, methodName] pair when possible.
     *
     * @param mixed $handler Raw route handler.
     * @return array{0: string, 1: string}|null
     */
    private function resolveControllerTarget(mixed $handler): ?array
    {
        if (is_string($handler) && str_contains($handler, '@')) {
            [$className, $methodName] = explode('@', $handler, 2);
            $className = ltrim(trim($className), '\\');
            $methodName = trim($methodName);

            if ($className !== '' && $methodName !== '') {
                return [$className, $methodName];
            }

            return null;
        }

        if (is_array($handler) && count($handler) === 2 && isset($handler[0], $handler[1]) && is_string($handler[1])) {
            $methodName = trim($handler[1]);

            if ($methodName === '') {
                return null;
            }

            if (is_string($handler[0]) && trim($handler[0]) !== '') {
                return [ltrim(trim($handler[0]), '\\'), $methodName];
            }

            if (is_object($handler[0])) {
                return [get_class($handler[0]), $methodName];
            }
        }

        return null;
    }

    /**
     * Instantiate all attributes of a given class from a reflection target.
     *
     * @template T of object
     * @param ReflectionClass<object>|ReflectionMethod $reflection Reflection target.
     * @param class-string<T> $attributeClass Attribute class name.
     * @return array<int, T>
     */
    private function instantiateAttributes(ReflectionClass|ReflectionMethod $reflection, string $attributeClass): array
    {
        $instances = [];

        foreach ($reflection->getAttributes($attributeClass) as $attribute) {
            $instances[] = $attribute->newInstance();
        }

        return $instances;
    }
}
