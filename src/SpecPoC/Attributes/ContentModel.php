<?php declare(strict_types=1);

namespace Nelmio\ApiDocBundle\SpecPoC\Attributes;

use OpenApi\Spec as OA;

#[\Attribute(\Attribute::TARGET_ALL | \Attribute::IS_REPEATABLE)]
final class ContentModel extends OA\MediaType\Json
{
    public function __construct(string $of)
    {
        // OA\MediaType has no ref; the Json shortcut does. A class name as ref is
        // resolved like any other reference: by a resolver.
        parent::__construct(ref: $of);
    }
}
