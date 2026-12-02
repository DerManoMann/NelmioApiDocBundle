# swagger-php spec pipeline PoC

A rough proof of concept of NelmioApiDocBundle built on swagger-php's **[spec pipeline](https://zircote.github.io/swagger-php/guide/spec-attributes.html)** (`OpenApi\Spec`).

It started on swagger-php 6.8, when the spec pipeline was still beta, and was refreshed for 7.x.
Not complete, and not meant to be: the point is to show the concepts, so each piece is kept small.
Everything it uses is documented in [Extension points](https://zircote.github.io/swagger-php/guide/extension-points.html).

## Running it

```
php poc.php            # every controller
php poc.php mapquery   # just the ones whose name matches
```

Needs `zircote/swagger-php` 7.11 or later. It prints one YAML document per controller to stdout.
`php poc.php mapquery` prints:

```yaml
openapi: 3.1.0
info:
  title: 'NelmioApiDocBundle spec PoC'
  version: '0.1'
paths:
  /article_map_query_parameter:
    get:
      operationId: b49b6ff950d7d40f9ffafac2a8d5cc1b
      parameters:
        -
          name: someInt
          in: query
          required: true
          schema:
            type: integer
        ...
```

## The idea

Today the bundle builds the document itself and hands it to swagger-php. Here it is the other way round: swagger-php
builds the document, and the bundle's pieces are extension points it calls. Each piece only knows about Symfony.

`Run::build()` is the whole integration:

```php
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
```

The source is just the controller. Everything it references is pulled in by resolvers.

`NelmioPlugin` puts the pieces together, in one place:

```php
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
```

## The pieces

| Bundle today | In this PoC | Extension point |
|---|---|---|
| `ApiDocGenerator` | `Run::build()` | [`Builder`](https://zircote.github.io/swagger-php/reference/builder.html) |
| the bundle's DI wiring | `NelmioPlugin` | [plugins](https://zircote.github.io/swagger-php/guide/extension-points.html#plugins) |
| `documentation` config, `DefaultDescriber` | the plugin's `documentation` setting | `withDocument()` |
| `RouteDescriber`, class and method `#[Route]` | `ClassRouteTranslator`, `MethodRouteTranslator` | [translators](https://zircote.github.io/swagger-php/guide/extension-points.html#translators) |
| `SymfonyMapQueryParameterDescriber` | `MapQueryParameterTranslator` | translators |
| `SymfonyMapRequestPayloadDescriber`, `MapRequestPayloadProcessor` | `MapRequestPayloadTranslator`, `MapRequestPayloadAugmenter` (both stubs) | translators, [augmenters](https://zircote.github.io/swagger-php/guide/extension-points.html#augmenters) |
| `ObjectModelDescriber`, `ModelRegistry` | `ModelResolver` | [resolvers](https://zircote.github.io/swagger-php/guide/extension-points.html#resolvers) |
| `#[Model]` | `ContentModel`, or a class name as `ref` | [subclassing a spec attribute](https://zircote.github.io/swagger-php/guide/extension-points.html#subclassing-a-spec-attribute) |

**Translators** run while scanning, once per reflector, and turn a Symfony attribute into spec attributes. A
`#[Route]` on a method becomes an operation, so the spec attributes on that method nest into it as they would into an
`#[OA\Get]`.

**Resolvers** describe the classes the operations reference. swagger-php's own resolver handles a class with spec
attributes; `ModelResolver` is the fallback for one without, from its public properties. Types, including nested
classes and enums, are left to swagger-php. This is where nelmio's model describers would go.

**Augmenters** run over the assembled document; they are what processors were. `MapRequestPayload` is split across a
translator and an augmenter, as the method might also carry its own `#[OA\RequestBody]`, which the translator cannot see
from a single parameter. The augmenter stops at creating the request body.

**Attributes** are plain DTOs. `ContentModel` is sugar for `content: new Model(...)`; `OperationAttachable` carries a
`MapRequestPayload` up to its operation. There is no `Context` to build or pass down.

## Ideas not shown here

- serialization groups as one class [described more than once](https://zircote.github.io/swagger-php/guide/extension-points.html#describing-a-class-more-than-once), one component per group;
- `models.names` as a [component namer](https://zircote.github.io/swagger-php/guide/extension-points.html#component-names);
- JMS, FOSRest, API Platform or Hateoas support as plugins of their own;
- validator constraints and route requirements as augmenters;
- one `withDocument()` per area.

## Changes to the test controllers

Five files under `tests/Functional/Controller/` are converted to spec attributes **in place**, the four controllers
built here and `AbstractDocumentController`: `OpenApi\Attributes` → `OpenApi\Spec`, the few attributes spec spells
differently, and `Model` → `ContentModel` or a class name as `ref`. So this branch cannot run the bundle's functional
suite.

`InvokableController` was left on `OpenApi\Attributes`, and its `#[OA\Response]` is missing from the document.

## What it does not show

- No tests, DI, config, caching, or areas.
- Request body mapping stops at creating the object.
- Five controllers, chosen for the attributes they cover rather than for being representative.
- Generic instantiations do not each get their own schema. `GenericTypesController` gets four schemas where the
  bundle has eleven. Type arguments as qualifiers of a component key are probably the way there.
