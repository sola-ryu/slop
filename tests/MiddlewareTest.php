<?php

declare(strict_types=1);

namespace Slop\Tests;

use PHPUnit\Framework\TestCase;
use Slop\App;
use Slop\Container;
use Slop\HttpException;
use Slop\Request;
use Slop\Response;

/** Fixtures for controller resolution tests. */
class PlainController
{
    public function index(Request $request): array
    {
        return ['controller' => 'plain'];
    }
}

class InjectedController
{
    public function __construct(private Container $container)
    {}

    public function index(Request $request): array
    {
        return ['has_config' => $this->container->has('config')];
    }
}

class MiddlewareTest extends TestCase
{
    private function request(string $method = 'GET', string $path = '/'): Request
    {
        return new Request($method, $path);
    }

    public function testGlobalMiddlewareRunsBeforeAndAfterHandler(): void
    {
        $app = new App();
        $app->addMiddleware(function (Request $request, \Closure $next) {
            $response = $next($request);
            return $response->withHeader('X-Outer', '1');
        });
        $app->get('/x', fn () => 'ok');

        $res = $app->dispatch($this->request('GET', '/x'));
        $this->assertSame('1', $res->header('X-Outer'));
        $this->assertSame('ok', $res->body());
    }

    public function testMiddlewareOrderFirstAddedIsOutermost(): void
    {
        $app = new App();
        $log = [];

        $app->addMiddleware(function (Request $request, \Closure $next) use (&$log) {
            $log[] = 'outer-in';
            $response = $next($request);
            $log[] = 'outer-out';
            return $response;
        });
        $app->addMiddleware(function (Request $request, \Closure $next) use (&$log) {
            $log[] = 'inner-in';
            return $next($request);
        });
        $app->get('/x', function () use (&$log) {
            $log[] = 'handler';
            return 'ok';
        });

        $app->dispatch($this->request('GET', '/x'));
        $this->assertSame(['outer-in', 'inner-in', 'handler', 'outer-out'], $log);
    }

    public function testMiddlewareCanShortCircuit(): void
    {
        $app = new App();
        $app->addMiddleware(fn (Request $request, \Closure $next) => Response::json(['error' => 'blocked'], 403));
        $app->get('/x', fn () => 'should not run');

        $res = $app->dispatch($this->request('GET', '/x'));
        $this->assertSame(403, $res->status());
        $this->assertSame(['error' => 'blocked'], json_decode($res->body(), true));
    }

    public function testRouteMiddlewareRunsAfterGlobalAndOnlyOnItsRoute(): void
    {
        $app = new App();
        $app->addMiddleware(fn (Request $request, \Closure $next) => $next($request)->withHeader('X-Global', 'g'));

        $app->get('/guarded', fn () => 'ok')->addMiddleware(
            fn (Request $request, \Closure $next) => $next($request)->withHeader('X-Route', 'r'),
        );
        $app->get('/open', fn () => 'ok');

        $guarded = $app->dispatch($this->request('GET', '/guarded'));
        $this->assertSame('g', $guarded->header('X-Global'));
        $this->assertSame('r', $guarded->header('X-Route'));

        $open = $app->dispatch($this->request('GET', '/open'));
        $this->assertSame('g', $open->header('X-Global'));
        $this->assertNull($open->header('X-Route'));
    }

    public function testGlobalMiddlewareRunsOn404(): void
    {
        $app = new App();
        $app->addMiddleware(fn (Request $request, \Closure $next) => $next($request)->withHeader('X-Seen', 'yes'));

        $res = $app->dispatch($this->request('GET', '/nope'));
        $this->assertSame(404, $res->status());
        $this->assertSame('yes', $res->header('X-Seen'));
    }

    public function testHttpExceptionFromMiddlewareIsRendered(): void
    {
        $app = new App();
        $app->addMiddleware(function (Request $request, \Closure $next) {
            throw new HttpException('Unauthorized', 401);
        });
        $app->get('/x', fn () => 'ok');

        $res = $app->dispatch($this->request('GET', '/x'));
        $this->assertSame(401, $res->status());
        $this->assertSame('Unauthorized', json_decode($res->body(), true)['error']);
    }

    public function testControllerClassStringHandler(): void
    {
        $app = new App();
        $app->get('/plain', [PlainController::class, 'index']);

        $res = $app->dispatch($this->request('GET', '/plain'));
        $this->assertSame(['controller' => 'plain'], json_decode($res->body(), true));
    }

    public function testControllerWithRequiredConstructorReceivesContainer(): void
    {
        $app = new App();
        $app->get('/injected', [InjectedController::class, 'index']);

        $res = $app->dispatch($this->request('GET', '/injected'));
        $this->assertSame(['has_config' => true], json_decode($res->body(), true));
    }

    public function testContainerSeededWithAppConfigSession(): void
    {
        $app = new App();
        $container = $app->container();

        $this->assertSame($app, $container->get('app'));
        $this->assertSame($app->config(), $container->get('config'));
        $this->assertInstanceOf(\Slop\Session::class, $container->get('session'));
        $this->assertSame($container->get('session'), $container->get('session'), 'session factory memoizes');
    }
}
