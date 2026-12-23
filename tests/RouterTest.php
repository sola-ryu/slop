<?php

declare(strict_types=1);

namespace Slop\Tests;

use PHPUnit\Framework\TestCase;
use Slop\Router;

class RouterTest extends TestCase
{
    private function router(): Router
    {
        return new Router();
    }

    public function testExactMatch(): void
    {
        $router = $this->router();
        $router->add('GET', '/', fn () => 'root');

        $match = $router->match('GET', '/');
        $this->assertNotNull($match);
        $this->assertSame([], $match['params']);
        $this->assertSame('/', $match['route']->pattern);
    }

    public function testTrailingSlashIsNormalized(): void
    {
        $router = $this->router();
        $router->add('GET', '/users', fn () => 'x');

        $this->assertNotNull($router->match('GET', '/users/'));
        $this->assertNotNull($router->match('GET', 'users'));
    }

    public function testParamRouteExtractsParams(): void
    {
        $router = $this->router();
        $router->add('GET', '/users/{id}', fn () => 'x');

        $match = $router->match('GET', '/users/42');
        $this->assertNotNull($match);
        $this->assertSame(['id' => '42'], $match['params']);
    }

    public function testParamRouteRequiresSameSegmentCount(): void
    {
        $router = $this->router();
        $router->add('GET', '/users/{id}', fn () => 'x');

        $this->assertNull($router->match('GET', '/users/42/posts'));
        $this->assertNull($router->match('GET', '/users'));
    }

    public function testMethodMismatchDoesNotMatch(): void
    {
        $router = $this->router();
        $router->add('GET', '/x', fn () => 'x');

        $this->assertNull($router->match('POST', '/x'));
    }

    public function testMultiMethodRoute(): void
    {
        $router = $this->router();
        $router->add(['GET', 'POST'], '/x', fn () => 'x');

        $this->assertNotNull($router->match('GET', '/x'));
        $this->assertNotNull($router->match('POST', '/x'));
        $this->assertNull($router->match('DELETE', '/x'));
    }

    public function testExactBeatsParamRegardlessOfRegistrationOrder(): void
    {
        $router = $this->router();
        $router->add('GET', '/users/{id}', fn () => 'param');
        $router->add('GET', '/users/admin', fn () => 'exact');

        $match = $router->match('GET', '/users/admin');
        $this->assertNotNull($match);
        $this->assertSame('exact', ($match['route']->handler)());
    }

    public function testParamRoutesMatchInRegistrationOrder(): void
    {
        $router = $this->router();
        $router->add('GET', '/users/{id}', fn () => 'first');
        $router->add('GET', '/users/{name}', fn () => 'second');

        $match = $router->match('GET', '/users/1');
        $this->assertNotNull($match);
        $this->assertSame('first', ($match['route']->handler)());
    }

    public function testUnknownPathDoesNotMatch(): void
    {
        $this->assertNull($this->router()->match('GET', '/nothing'));
    }

    public function testConstraintMustMatch(): void
    {
        $router = $this->router();
        $router->add('GET', '/users/{id:\d+}', fn () => 'x');

        $this->assertNotNull($router->match('GET', '/users/42'));
        $this->assertNull($router->match('GET', '/users/abc'));
    }

    public function testWildcardTailMatchesRemainingSegments(): void
    {
        $router = $this->router();
        $router->add('GET', '/files/{...}', fn () => 'x');

        $match = $router->match('GET', '/files/a/b/c');
        $this->assertNotNull($match);
        $this->assertSame(['...' => 'a/b/c'], $match['params']);

        // The tail requires at least one segment.
        $this->assertNull($router->match('GET', '/files'));
    }

    public function testWildcardAfterParam(): void
    {
        $router = $this->router();
        $router->add('GET', '/users/{id}/{...}', fn () => 'x');

        $match = $router->match('GET', '/users/5/posts/2');
        $this->assertNotNull($match);
        $this->assertSame(['id' => '5', '...' => 'posts/2'], $match['params']);
    }

    public function testNamedRouteUrlGeneration(): void
    {
        $router = $this->router();
        $router->add('GET', '/users/{id}', fn () => 'x', 'user.show');

        $this->assertSame('/users/5', $router->url('user.show', ['id' => 5]));
    }

    public function testUrlGenerationFillsWildcardTail(): void
    {
        $router = $this->router();
        $router->add('GET', '/files/{...}', fn () => 'x', 'files.browse');

        $this->assertSame('/files/a/b', $router->url('files.browse', ['...' => ['a', 'b']]));
    }

    public function testUrlUnknownNameThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->router()->url('nope');
    }

    public function testUrlMissingParamThrows(): void
    {
        $router = $this->router();
        $router->add('GET', '/users/{id}', fn () => 'x', 'user.show');

        $this->expectException(\InvalidArgumentException::class);
        $router->url('user.show');
    }

    public function testAllowedMethods(): void
    {
        $router = $this->router();
        $router->add('GET', '/x', fn () => 'x');
        $router->add('POST', '/x', fn () => 'x');
        $router->add('GET', '/users/{id}', fn () => 'x');

        $this->assertSame(['GET', 'POST'], $router->allowedMethods('/x'));
        $this->assertSame(['GET'], $router->allowedMethods('/users/1'));
        $this->assertSame([], $router->allowedMethods('/nothing'));
    }

    public function testHeadMatchesGetRoutes(): void
    {
        $router = $this->router();
        $router->add('GET', '/x', fn () => 'x');

        $this->assertNotNull($router->match('HEAD', '/x'));
        $this->assertNull($router->match('HEAD', '/other'));
    }

    public function testAllReturnsRoutesInRegistrationOrder(): void
    {
        $router = $this->router();
        $router->add('GET', '/a', fn () => 'a');
        $router->add(['GET', 'POST'], '/b', fn () => 'b');
        $router->add('GET', '/c/{id}', fn () => 'c');

        $routes = $router->all();
        $this->assertCount(3, $routes, 'multi-method routes appear once');
        $this->assertSame('/a', $routes[0]->pattern);
        $this->assertSame('/b', $routes[1]->pattern);
        $this->assertSame('/c/{id}', $routes[2]->pattern);
    }
}
