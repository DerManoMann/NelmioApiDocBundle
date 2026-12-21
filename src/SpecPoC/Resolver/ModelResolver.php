<?php declare(strict_types=1);

namespace Nelmio\ApiDocBundle\SpecPoC\Resolver;

use OpenApi\Assembler;
use OpenApi\Contracts\KeyResolverInterface;
use OpenApi\Resolver\Concerns\KeyResolverTrait;
use OpenApi\Spec as OA;
use OpenApi\Specification\ComponentKey;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Describe a referenced class that has no spec attributes, from its public properties.
 *
 * Runs after swagger-php's own resolver, so a class with attributes is described by those.
 * Types are left to swagger-php, including properties typed with another class: those become
 * references, which bring that class back here.
 *
 * A `groups` qualifier, as `#[Serialize]` adds from its context, keeps the properties in one of those
 * serializer groups, and the namer names each such description apart.
 * This is where nelmio's model describers would go: JMS, forms...
 */
class ModelResolver implements KeyResolverInterface
{
    use KeyResolverTrait;

    public function resolveKey(ComponentKey $key, Assembler $assembler): bool
    {
        $groups = $key->qualifiers['groups'] ?? null;
        if ($key->typeArguments !== [] || array_diff_key($key->qualifiers, ['groups' => true]) !== []
            || (!class_exists($key->class) && !enum_exists($key->class))) {
            return false;
        }

        $class = new \ReflectionClass($key->class);
        $schema = (new OA\Schema(component: $key->isPlain() ? $class->getShortName() : null))->setReflector($class);

        if (!$class->isEnum()) {
            foreach ($class->getProperties(\ReflectionProperty::IS_PUBLIC) as $reflector) {
                if (null !== $groups && !$this->inGroups($reflector, (array) $groups)) {
                    continue;
                }
                $schema->properties[] = (new OA\Property(property: $reflector->getName()))->setReflector($reflector);
            }
        }

        $assembler->getSpecification()->add($key->isPlain() ? $schema : $schema->setComponentKey($key));

        return true;
    }

    /**
     * @param list<string> $groups
     */
    protected function inGroups(\ReflectionProperty $reflector, array $groups): bool
    {
        foreach ($reflector->getAttributes(Groups::class) as $attribute) {
            if (array_intersect($attribute->newInstance()->groups, $groups) !== []) {
                return true;
            }
        }

        return false;
    }
}
