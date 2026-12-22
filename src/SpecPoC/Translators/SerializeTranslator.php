<?php declare(strict_types=1);

namespace Nelmio\ApiDocBundle\SpecPoC\Translators;

use OpenApi\Assembler\AbstractAttributeTranslator;
use OpenApi\Contracts\TypeResolverAwareInterface;
use OpenApi\Spec as OA;
use OpenApi\Type\TypeResolver;
use OpenApi\Type\TypeResolverAwareTrait;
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
 * typed from the return type, docblock included, given to the schema as a type expression, so
 * swagger-php types it as it types a property and a class becomes a reference that the resolvers
 * describe. The serializer groups go on each such reference as a qualifier, so each set of groups is
 * a component of its own.
 *
 * A response the method declares itself for the same status code is kept and only completed.
 */
class SerializeTranslator extends AbstractAttributeTranslator implements TypeResolverAwareInterface
{
    use TypeResolverAwareTrait;

    // the builder's type resolver; a swagger-php that does not hand it to translators leaves it to a default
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
        $this->typeResolver ??= new TypeResolver();
        $expression = $this->typeResolver->typeExpressionOf($method);
        if (null === $expression || \in_array($expression, ['void', 'never', 'null'], true)) {
            return null;
        }

        $qualifiers = isset($context['groups']) ? ['groups' => (array) $context['groups']] : [];

        return (new OA\Schema())->setTypeExpression($expression, $qualifiers)->setReflector($method);
    }
}
