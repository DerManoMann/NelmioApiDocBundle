<?php declare(strict_types=1);

namespace Nelmio\ApiDocBundle\SpecPoC;

use Nelmio\ApiDocBundle\Tests\Functional\Controller\GenericTypesController;
use Nelmio\ApiDocBundle\Tests\Functional\Controller\InvoiceDocumentController;
use Nelmio\ApiDocBundle\Tests\Functional\Controller\InvokableController;
use Nelmio\ApiDocBundle\Tests\Functional\Controller\MapQueryParameterController;
use Nelmio\ApiDocBundle\Tests\Functional\Controller\MapRequestPayloadController;
use Nelmio\ApiDocBundle\Tests\Functional\Controller\SerializeController;
use OpenApi\Builder;
use ReflectionClass;
use Symfony\Component\Console\Logger\ConsoleLogger;
use Symfony\Component\Console\Output\ConsoleOutput;

/**
 * PoC of how NelmioApiDocBundle could leverage the new swagger-php spec pipeline...
 *
 * The implemented way of handling MapRequestPayload does work, but is probably not the best way to do it.
 * Alternatives would be to lean more on the captured reflectors:
 * - Iterate over all operations (we do have all due to the Route translators) and inspect their reflectors to find MapRequestPayload attributes
 * - Simplify MapRequestPayloadTranslator to just wrap MapRequestPayload in a plain attachable. Unmerged Attachables have their own slot in Specification
 *   and therefore can be handled by an Augmenter later on. Again, reflectors would help associate with the correct Operation.
 */
class Run
{
    public function poc(?string $only = null): void
    {
        $controllers = [
            MapQueryParameterController::class,
            GenericTypesController::class,
            InvoiceDocumentController::class,
            InvokableController::class,
            MapRequestPayloadController::class,
            SerializeController::class,
        ];

        foreach ($controllers as $className) {
            $shortName = (new ReflectionClass($className))->getShortName();
            if (null !== $only && !str_contains(strtolower($shortName), strtolower($only))) {
                continue;
            }

            echo "\n=== {$shortName} ==============================================\n\n";
            $this->build($className);
        }
    }

    public function build(string $className): void
    {
        $result = (new Builder(new ConsoleLogger(new ConsoleOutput())))
            ->setMode(Builder\Mode::SPEC)
            ->addSource(new ReflectionClass($className))
            ->withPlugins([
                NelmioPlugin::class => [
                    // `nelmio_api_doc.documentation`
                    'documentation' => [
                        'openapi' => '3.1.0',
                        'info' => ['title' => 'NelmioApiDocBundle spec PoC', 'version' => '0.1'],
                    ],
                ],
            ])
            ->build();

        echo $result->toYaml();
    }
}
