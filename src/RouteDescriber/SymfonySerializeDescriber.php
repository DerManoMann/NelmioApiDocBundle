<?php

/*
 * This file is part of the NelmioApiDocBundle package.
 *
 * (c) Nelmio
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nelmio\ApiDocBundle\RouteDescriber;

use Nelmio\ApiDocBundle\Describer\ModelRegistryAwareInterface;
use Nelmio\ApiDocBundle\Describer\ModelRegistryAwareTrait;
use Nelmio\ApiDocBundle\OpenApiPhp\Util;
use Nelmio\ApiDocBundle\TypeDescriber\TypeDescriberInterface;
use OpenApi\Spec as OA;
use OpenApi\Specification;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Serialize;
use Symfony\Component\Routing\Route;
use Symfony\Component\TypeInfo\Exception\UnsupportedException;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\BuiltinType;
use Symfony\Component\TypeInfo\TypeIdentifier;
use Symfony\Component\TypeInfo\TypeResolver\TypeResolver;
use Symfony\Component\TypeInfo\TypeResolver\TypeResolverInterface;

final class SymfonySerializeDescriber implements RouteDescriberInterface, ModelRegistryAwareInterface
{
    use ModelRegistryAwareTrait;
    use RouteDescriberTrait;

    private const MEDIA_TYPES = [
        'json' => 'application/json',
        'xml' => 'application/xml',
    ];

    private TypeResolverInterface $typeResolver;

    /**
     * @param string[] $mediaTypes
     */
    public function __construct(
        private array $mediaTypes,
        private TypeDescriberInterface $typeDescriber,
        ?TypeResolverInterface $typeResolver = null,
    ) {
        $this->typeResolver = $typeResolver ?? TypeResolver::create();
    }

    public function describe(Specification $specification, Route $route, \ReflectionMethod $reflectionMethod): void
    {
        $attributes = $reflectionMethod->getAttributes(Serialize::class);
        if ([] === $attributes) {
            return;
        }

        $attribute = $attributes[0]->newInstance();
        $returnType = $this->resolveReturnType($reflectionMethod);

        // The framework serializes the controller result only when it is not already a Response,
        // so the attribute has no effect at all on such a method.
        if (null !== $returnType && $returnType->isIdentifiedBy(Response::class)) {
            return;
        }

        $type = null !== $returnType ? $this->describableType($returnType, $attribute->context) : null;

        foreach ($this->getOperations($specification, $route) as $operation) {
            $response = Util::getResponse($operation, $attribute->code);
            $response->description ??= '';

            $this->describeHeaders($response, $attribute);

            if (null === $type || null !== $response->content) {
                continue;
            }

            foreach ($this->mediaTypes as $mediaType) {
                if (!isset(self::MEDIA_TYPES[$mediaType])) {
                    throw new \InvalidArgumentException('Unsupported media type');
                }

                $content = Util::getMediaType($response, self::MEDIA_TYPES[$mediaType]);
                $this->typeDescriber->describe($type, $content->schema ??= new OA\Schema(), $attribute->context);
            }
        }
    }

    private function resolveReturnType(\ReflectionMethod $reflectionMethod): ?Type
    {
        if (null === $reflectionMethod->getReturnType()) {
            return null;
        }

        try {
            return $this->typeResolver->resolve($reflectionMethod);
        } catch (UnsupportedException) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function describableType(Type $type, array $context): ?Type
    {
        // Type::isIdentifiedBy(TypeIdentifier::NULL) is true for every nullable type, so the
        // identifier has to be compared on the builtin type itself.
        if ($type instanceof BuiltinType && \in_array(
            $type->getTypeIdentifier(),
            [TypeIdentifier::VOID, TypeIdentifier::NEVER, TypeIdentifier::NULL],
            true,
        )) {
            return null;
        }

        if ($this->typeDescriber instanceof ModelRegistryAwareInterface) {
            $this->typeDescriber->setModelRegistry($this->modelRegistry);
        }

        return $this->typeDescriber->supports($type, $context) ? $type : null;
    }

    private function describeHeaders(OA\Response $response, Serialize $attribute): void
    {
        foreach (array_keys($attribute->headers) as $name) {
            $name = (string) $name;
            if ('content-type' === strtolower($name)) {
                continue;
            }

            $header = $this->getHeader($response, $name);
            $header->required ??= true;
            $header->schema ??= new OA\Schema();
            if (!$header->schema instanceof OA\Schema\Ref) {
                $header->schema->type ??= 'string';
            }
        }
    }

    private function getHeader(OA\Response $response, string $name): OA\Header
    {
        foreach ($response->headers ?? [] as $header) {
            if ($header->header === $name) {
                return $header;
            }
        }

        $header = new OA\Header(header: $name);
        $response->headers ??= [];
        $response->headers[] = $header;

        return $header;
    }
}
