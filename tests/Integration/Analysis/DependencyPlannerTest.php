<?php

use Keepsuit\Liquid\Analysis\DependencyPlanner;
use Keepsuit\Liquid\EnvironmentFactory;
use Keepsuit\Liquid\Tags\Custom\DynamicRenderTag;

function loadingPlan(string $root, array $partials = []): Keepsuit\Liquid\Analysis\DependencyPlan
{
    $environment = EnvironmentFactory::new()->setFilesystem(new Keepsuit\Liquid\Tests\Stubs\StubFileSystem($partials))->build();

    return (new DependencyPlanner(fn (string $name) => $environment->parseString($partials[$name], $name)))
        ->analyse($environment->parseString($root));
}

test('planner follows aliases and nested snippets without executing them', function () {
    $plan = loadingPlan('{% assign selected = collection.products %}{% for p in selected reversed limit: 24 offset: 3 %}{% render "card", item: p %}{% endfor %}', [
        'card' => '{{ item.title | escape }}{% render "price" with item as money %}{% for v in item.variants %}{{ v.title }}{% endfor %}',
        'price' => '{{ money.price_formatted }}',
    ]);
    expect($plan->fields('collection.products.*'))->toContain('title', 'price_formatted', 'variants');
    expect($plan->fields('collection.products.*.variants.*'))->toBe(['title']);
    expect($plan->templates)->toBe(['card', 'price']);
    expect($plan->loops[0])->toBe(['path' => 'collection.products', 'limit' => 24, 'offset' => 3, 'reversed' => true, 'static_window' => true]);
    expect(json_decode(json_encode($plan), true)['version'])->toBe(1);
    expect($plan->runtimeReasons)->not->toContain('analysis budget exceeded');
});

test('planner marks dynamic lookups and preserves their input dependencies', function () {
    $plan = loadingPlan('{% for p in collection.products limit: page_size %}{{ p[field] }}{{ p.metafields[namespace][key] }}{% endfor %}');
    expect($plan->paths)->toContain('collection.products.*.*', 'field', 'namespace', 'key', 'page_size');
    expect($plan->runtimeReasons)->toContain('dynamic bracket lookup');
    expect($plan->loops[0]['static_window'])->toBeFalse();
});

test('planner does not claim aliases survive conditional assignments or filters', function () {
    $plan = loadingPlan('{% assign item = product %}{% if customer.a %}{% assign item = other %}{% endif %}{{ item.title }}{% assign items = collection.products | sort: "title" %}{% for x in items limit: 2 %}{{ x.title }}{% endfor %}');
    expect($plan->paths)->not->toContain('product.title', 'other.title', 'collection.products.*.title');
    expect($plan->loops[0]['static_window'])->toBeFalse();
});

test('planner limits recursive snippets and reuses no previous analysis state', function () {
    $env = EnvironmentFactory::new()->setFilesystem(new Keepsuit\Liquid\Tests\Stubs\StubFileSystem(['loop' => '']))->build();
    $partial = $env->parseString('{% render "loop" %}{{ product.title }}');
    $planner = new DependencyPlanner(fn (string $name) => $partial);
    $first = $planner->analyse($partial);
    $second = $planner->analyse($env->parseString('{{ customer.id }}'));
    expect($first->runtimeReasons)->toContain('recursive snippet');
    expect($second->paths)->toBe(['customer.id']);
    expect($second->templates)->toBe([]);
});

test('planner reports dynamic snippets without trying to load a guessed name', function () {
    $env = EnvironmentFactory::new()->registerTag(DynamicRenderTag::class)->build();
    $planner = new DependencyPlanner(function (string $name): never {
        throw new RuntimeException('Must not guess snippet');
    });
    $plan = $planner->analyse($env->parseString('{% render snippet, product: product %}'));
    expect($plan->runtimeReasons)->toContain('dynamic snippet name');
    expect($plan->paths)->toContain('snippet', 'product');
});

test('planner bounds work while traversing repeated static renders', function () {
    /** @var array<string, string> $partials */
    $partials = [];
    for ($index = 0; $index < 40; $index++) {
        $partials['s'.$index] = $index === 39
            ? '{{ product.title }}'
            : "{% if a %}{% render 's".($index + 1)."' %}{% render 's".($index + 1)."' %}{% endif %}{{ product.title }}";
    }
    $environment = EnvironmentFactory::new()->setFilesystem(new Keepsuit\Liquid\Tests\Stubs\StubFileSystem($partials))->build();
    $loadCalls = 0;
    $planner = new DependencyPlanner(function (string $name) use ($environment, $partials, &$loadCalls) {
        $loadCalls++;

        return $environment->parseString($partials[$name], $name);
    });
    $root = $environment->parseString("{% render 's0' %}");

    $start = hrtime(true);
    $plan = $planner->analyse($root);
    $elapsed = (hrtime(true) - $start) / 1_000_000_000;

    expect($elapsed)->toBeLessThan(2);
    expect($plan->runtimeReasons)->toContain('analysis budget exceeded');
    expect($loadCalls)->toBeLessThanOrEqual(40);
    expect($plan->templates)->toContain('s0');
});

test('explicit snippet arguments override its implicit variable alias', function () {
    $plan = loadingPlan('{% for p in collection.products limit: 2 %}{% render "card", card: p %}{% endfor %}', ['card' => '{{ card.title }}']);
    expect($plan->fields('collection.products.*'))->toBe(['title']);
});

test('assignment invalidation consumes the same budget as dependency discovery', function () {
    $environment = EnvironmentFactory::new()->build();
    $source = str_repeat('{% if enabled %}', 8).'{{ product.title }}'.str_repeat('{% endif %}', 8);
    $template = $environment->parseString($source);
    $planner = new DependencyPlanner(fn (string $name) => $template, maxVisits: 50);

    $plan = $planner->analyse($template);

    expect($plan->paths)->toContain('product.title');
    expect($plan->runtimeReasons)->toContain('analysis budget exceeded');
    expect((new DependencyPlanner(fn (string $name) => $template))->analyse($template)->runtimeReasons)
        ->not->toContain('analysis budget exceeded');
});

test('exhausted dependency discovery does not load another partial', function () {
    $environment = EnvironmentFactory::new()
        ->setFilesystem(new Keepsuit\Liquid\Tests\Stubs\StubFileSystem(['card' => '']))->build();
    $template = $environment->parseString('{% render "card", item: product %}');
    $planner = new DependencyPlanner(function (string $name): never {
        throw new RuntimeException('Exhausted analysis must not load a partial.');
    }, maxVisits: 3);

    expect($planner->analyse($template)->runtimeReasons)->toContain('analysis budget exceeded');
});
