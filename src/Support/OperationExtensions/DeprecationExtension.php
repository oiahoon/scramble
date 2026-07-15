<?php

namespace Dedoc\Scramble\Support\OperationExtensions;

use Dedoc\Scramble\Extensions\OperationExtension;
use Dedoc\Scramble\Infer\Reflector\ClassReflector;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\PhpDoc;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Support\Str;
use PHPStan\PhpDocParser\Ast\PhpDoc\DeprecatedTagValueNode;
use ReflectionAttribute;
use ReflectionMethod;

/**
 * Extension to add deprecation notice to the operation description
 * Skips if method is not deprecated
 * If a whole class is deprecated, all methods are deprecated, only add the description if exists
 */
class DeprecationExtension extends OperationExtension
{
    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        if (! $routeInfo->reflectionAction() || $this->isExplicitlyMarkedNotDeprecated($routeInfo)) {
            return;
        }

        $reflectionAction = $routeInfo->reflectionAction();

        $deprecatedClassTags = $reflectionAction instanceof ReflectionMethod
            ? $this->getClassDeprecatedTagValues($reflectionAction->getDeclaringClass()->getName())
            : [];
        $deprecatedTags = $routeInfo->phpDoc()->getDeprecatedTagValues();
        $deprecatedAttribute = $reflectionAction instanceof ReflectionMethod
            ? ($reflectionAction->getAttributes(\Deprecated::class)[0] ?? null)
            : null;

        // Skip if no deprecations found
        if (! $deprecatedClassTags && ! $deprecatedTags && ! $deprecatedAttribute) {
            return;
        }

        $description = Str::of($this->generateDescription($deprecatedClassTags));

        if ($description->isNotEmpty()) {
            $description = $description->append("\n\n");
        }

        $methodDescription = $this->generateDescription($deprecatedTags);
        $description = $description->append($methodDescription !== ''
            ? $methodDescription
            : $this->generateAttributeDescription($deprecatedAttribute));

        $operation
            ->description((string) $description)
            ->deprecated(true);
    }

    protected function isExplicitlyMarkedNotDeprecated(RouteInfo $routeInfo): bool
    {
        return $routeInfo->phpDoc()->getTagsByName('@notDeprecated')
            || $routeInfo->phpDoc()->getTagsByName('@not-deprecated'); // inconsistent alias.
    }

    /**
     * @return array<DeprecatedTagValueNode>
     */
    protected function getClassDeprecatedTagValues(string $fqdn): array
    {
        $reflector = ClassReflector::make($fqdn);
        $classPhpDocString = $reflector->getReflection()->getDocComment();

        if ($classPhpDocString === false) {
            return [];
        }

        return array_values(PhpDoc::parse($classPhpDocString)->getDeprecatedTagValues());
    }

    /**
     * @param  array<DeprecatedTagValueNode>  $deprecatedTagValues
     */
    private function generateDescription(array $deprecatedTagValues): string
    {
        return implode("\n", array_map(fn ($tag) => $tag->description, $deprecatedTagValues));
    }

    /**
     * @param  ReflectionAttribute<object>|null  $deprecatedAttribute
     */
    private function generateAttributeDescription(?ReflectionAttribute $deprecatedAttribute): string
    {
        if (! $deprecatedAttribute) {
            return '';
        }

        $arguments = $deprecatedAttribute->getArguments();
        $message = $arguments['message'] ?? $arguments[0] ?? null;
        $since = $arguments['since'] ?? $arguments[1] ?? null;

        return implode(' ', array_filter(
            [$since, $message],
            fn ($argument) => is_string($argument) && $argument !== '',
        ));
    }
}
