<?php

declare(strict_types=1);

namespace Slop\Tests;

use PHPUnit\Framework\TestCase;
use Slop\Container;

class ContainerTest extends TestCase
{
    public function testInstanceAndFactoryResolution(): void
    {
        $container = new Container();
        $container->instance('config', ['a' => 1]);

        $calls = 0;
        $container->set('service', function () use (&$calls) {
            $calls++;
            return new \stdClass();
        });

        $this->assertSame(['a' => 1], $container->get('config'));
        $first = $container->get('service');
        $second = $container->get('service');
        $this->assertSame($first, $second, 'factory result should be memoized');
        $this->assertSame(1, $calls);
    }

    public function testFactoryReceivesContainer(): void
    {
        $container = new Container();
        $container->instance('dep', 'D');
        $container->set('svc', fn (Container $c) => $c->get('dep') . '-used');

        $this->assertSame('D-used', $container->get('svc'));
    }

    public function testMissingReturnsDefault(): void
    {
        $container = new Container();
        $this->assertNull($container->get('nope'));
        $this->assertSame('fallback', $container->get('nope', 'fallback'));
        $this->assertFalse($container->has('nope'));
        $container->instance('config', []);
        $this->assertTrue($container->has('config'));
    }
}
