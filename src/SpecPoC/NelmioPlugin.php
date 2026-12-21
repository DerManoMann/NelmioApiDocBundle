<?php declare(strict_types=1);

namespace Nelmio\ApiDocBundle\SpecPoC;

use Nelmio\ApiDocBundle\SpecPoC\Augmenter\MapRequestPayloadAugmenter;
use Nelmio\ApiDocBundle\SpecPoC\Resolver\ModelResolver;
use Nelmio\ApiDocBundle\SpecPoC\Translators\ClassRouteTranslator;
use Nelmio\ApiDocBundle\SpecPoC\Translators\MapQueryParameterTranslator;
use Nelmio\ApiDocBundle\SpecPoC\Translators\MapRequestPayloadTranslator;
use Nelmio\ApiDocBundle\SpecPoC\Translators\MethodRouteTranslator;
use Nelmio\ApiDocBundle\SpecPoC\Translators\SerializeTranslator;
use OpenApi\Augmenter;
use OpenApi\Builder\Hooks;
use OpenApi\Contracts\PluginInterface;
use OpenApi\Resolver;
use OpenApi\Utils\AttributeFactory;
use OpenApi\Utils\Pipeline;
use OpenApi\Utils\TypedList;

/**
 * Everything nelmio adds to swagger-php, in one place.
 *
 * - translators: Symfony attributes (routes, argument mapping) become spec attributes
 * - resolvers: describe the classes the operations reference (models)
 * - augmenters: what nelmio's processors do
 * - the base document: the `documentation` config
 */
class NelmioPlugin implements PluginInterface
{
    public function configure(Hooks $hooks, array $config): void
    {
        if ($documentation = $config['documentation'] ?? null) {
            $hooks->withDocument($documentation);
        }

        $hooks
            ->withAttributeFactory(fn (AttributeFactory $attributeFactory) => $attributeFactory
                ->withTranslators(fn (TypedList $translators) => $translators
                    ->add(new ClassRouteTranslator())
                    ->add(new MethodRouteTranslator())
                    ->add(new MapQueryParameterTranslator())
                    ->add(new MapRequestPayloadTranslator())
                    ->add(new SerializeTranslator())
                )
            )
            ->withResolver(fn (Resolver $resolver) => $resolver
                ->withResolvers(fn (TypedList $resolvers) => $resolvers
                    ->add(new ModelResolver())
                )
            )
            ->withAugmenters(fn (Pipeline $augmenters) => $augmenters
                ->insert(new MapRequestPayloadAugmenter(), Augmenter\Names::class)
            );
    }
}
