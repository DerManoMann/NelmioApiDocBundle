<?php declare(strict_types=1);

namespace Nelmio\ApiDocBundle\SpecPoC\Resolver;

use OpenApi\Assembler;
use OpenApi\Contracts\KeyResolverInterface;
use OpenApi\Resolver\Concerns\KeyResolverTrait;
use OpenApi\Spec as OA;
use OpenApi\Specification\ComponentKey;

/**
 * Describe a referenced class that has no spec attributes, from its public properties.
 *
 * Runs after swagger-php's own resolver, so a class with attributes is described by those.
 * Types are left to swagger-php, including properties typed with another class: those become
 * references, which bring that class back here.
 *
 * This is where nelmio's model describers would go: serializer groups, JMS, forms...
 */
class ModelResolver implements KeyResolverInterface
{
    use KeyResolverTrait;

    public function resolveKey(ComponentKey $key, Assembler $assembler): bool
    {
        if (!$key->isPlain() || (!class_exists($key->class) && !enum_exists($key->class))) {
            return false;
        }

        $class = new \ReflectionClass($key->class);
        $schema = (new OA\Schema(component: $class->getShortName()))->setReflector($class);

        if (!$class->isEnum()) {
            foreach ($class->getProperties(\ReflectionProperty::IS_PUBLIC) as $reflector) {
                $schema->properties[] = (new OA\Property(property: $reflector->getName()))->setReflector($reflector);
            }
        }

        $assembler->getSpecification()->add($schema);

        return true;
    }
}
