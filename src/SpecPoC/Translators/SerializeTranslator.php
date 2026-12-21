<?php declare(strict_types=1);

namespace Nelmio\ApiDocBundle\SpecPoC\Translators;

use OpenApi\Assembler\AbstractAttributeTranslator;
use OpenApi\Spec as OA;
use OpenApi\Type\SchemaType;
use OpenApi\Type\TypeResolver;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionClassConstant;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Serialize;

/**
 * Translate `#[Serialize]` on a controller method into the response it produces.
 *
 * The response nests into the method's operation like any spec attribute on the method. The body is
 * typed from the return type, read by swagger-php's type resolver (docblock included), and a class
 * becomes a reference that the resolvers describe. The serializer groups go on that reference as a
 * qualifier, so each set of groups is a component of its own.
 *
 * A response the method declares itself for the same status code is kept and only completed.
 */
class SerializeTranslator extends AbstractAttributeTranslator
{
    // translators are not handed the builder's type resolver, so this one makes its own
    protected ?TypeResolver $typeResolver = null;

    public function getAttributes(ReflectionClassConstant|ReflectionParameter|ReflectionMethod|ReflectionClass|ReflectionProperty $reflector): array
    {
        if (!($reflector instanceof ReflectionMethod)) {
            return [];
        }

        return $reflector->getAttributes(Serialize::class, ReflectionAttribute::IS_INSTANCEOF);
    }

    public function translate(array $attributes, array $created, ReflectionClassConstant|ReflectionParameter|ReflectionMethod|ReflectionClass|ReflectionProperty $reflector): array
    {
        $processed = $attributes;

        foreach ($created as $attribute) {
            if (!$attribute instanceof Serialize || !$reflector instanceof ReflectionMethod) {
                continue;
            }

            // the framework serializes the result only when it is not a Response already
            $returnType = $reflector->getReturnType();
            if ($returnType instanceof \ReflectionNamedType && is_a($returnType->getName(), Response::class, true)) {
                continue;
            }

            $response = $this->findResponse($attributes, $attribute->code);
            if (null === $response) {
                $processed[] = $response = new OA\Response(response: $attribute->code, description: '');
            }

            foreach (array_keys($attribute->headers) as $name) {
                if ('content-type' !== strtolower((string) $name)) {
                    $response->headers ??= [];
                    $response->headers[] = new OA\Header(header: (string) $name, required: true, schema: new OA\Schema(type: 'string'));
                }
            }

            if (null === $response->content && null !== ($schema = $this->bodySchema($reflector, $attribute->context))) {
                $response->content = [new OA\MediaType(mediaType: 'application/json', schema: $schema)];
            }
        }

        return $processed;
    }

    /**
     * @param array<object> $attributes
     */
    protected function findResponse(array $attributes, int $code): ?OA\Response
    {
        foreach ($attributes as $attribute) {
            if ($attribute instanceof OA\Response && (string) $attribute->response === (string) $code) {
                return $attribute;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $context
     */
    protected function bodySchema(ReflectionMethod $method, array $context): ?OA\Schema
    {
        if (null === $method->getReturnType()) {
            return null;
        }

        $this->typeResolver ??= new TypeResolver();
        $type = $this->typeResolver->resolve($method);
        if (null === $type || null === $type->type && null === $type->oneOf || \in_array($type->type, ['void', 'never', 'null'], true)) {
            return null;
        }

        $qualifiers = isset($context['groups']) ? ['groups' => (array) $context['groups']] : null;

        return $this->toSchema($type, $qualifiers);
    }

    /**
     * @param array<string, mixed>|null $qualifiers
     */
    protected function toSchema(SchemaType $type, ?array $qualifiers): OA\Schema
    {
        if ($type->isRef()) {
            $ref = new OA\Schema\Ref(ref: $type->type, qualifiers: $qualifiers);

            return $type->nullable ? new OA\Schema(oneOf: [$ref], nullable: true) : $ref;
        }

        return new OA\Schema(
            type: $type->type,
            format: $type->format,
            nullable: $type->nullable,
            items: $type->items ? $this->toSchema($type->items, $qualifiers) : null,
            additionalProperties: $type->additionalProperties instanceof SchemaType
                ? $this->toSchema($type->additionalProperties, $qualifiers)
                : $type->additionalProperties,
            oneOf: null !== $type->oneOf
                ? array_map(fn (SchemaType $member): OA\Schema => $this->toSchema($member, $qualifiers), $type->oneOf)
                : null,
        );
    }
}
