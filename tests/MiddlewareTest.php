<?php

declare(strict_types=1);

namespace Slop\Tests;

use PHPUnit\Framework\TestCase;
use Slop\App;
use Slop\Container;
use Slop\HttpException;
use Slop\Middleware;
use Slop\Request;
use Slop\Response;
use Slop\Session;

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
    private function request(string $method = 'GET', string $path = '/', array $headers = []): Request
    {
        return new Request($method, $path, headers: $headers);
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

    public function testBasicAuthMiddleware(): void
    {
        $app = new App();
        $app->addMiddleware(Middleware::basicAuth('alan', 'slop'));
        $app->get('/secret', fn () => 'open');

        $ok = $app->dispatch($this->request('GET', '/secret', [
            'Authorization' => 'Basic ' . base64_encode('alan:slop'),
        ]));
        $this->assertSame(200, $ok->status());
        $this->assertSame('open', $ok->body());

        $wrong = $app->dispatch($this->request('GET', '/secret', [
            'Authorization' => 'Basic ' . base64_encode('alan:nope'),
        ]));
        $this->assertSame(401, $wrong->status());
        $this->assertStringContainsString('Basic realm=', (string) $wrong->header('WWW-Authenticate'));

        $none = $app->dispatch($this->request('GET', '/secret'));
        $this->assertSame(401, $none->status());
    }

    public function testSessionGuardMiddleware(): void
    {
        $session = new Session('guard-test-' . uniqid());
        $session->start();
        $_SESSION = [];

        $app = new App();
        $app->addMiddleware(Middleware::sessionGuard($session, 'user'));
        $app->get('/me', fn () => 'profile');

        $anon = $app->dispatch($this->request('GET', '/me'));
        $this->assertSame(401, $anon->status());

        $session->set('user', 'alan');
        $authed = $app->dispatch($this->request('GET', '/me'));
        $this->assertSame(200, $authed->status());
        $this->assertSame('profile', $authed->body());

        $session->destroy();
        $_SESSION = [];
    }

    public function testCorsPreflightAndSimpleRequest(): void
    {
        $app = new App();
        $app->addMiddleware(Middleware::cors(['https://good.example']));
        $app->get('/api/x', fn () => ['ok' => true]);

        $preflight = $app->dispatch($this->request('OPTIONS', '/api/x', [
            'Origin' => 'https://good.example',
            'Access-Control-Request-Headers' => 'X-Foo',
        ]));
        $this->assertSame(204, $preflight->status());
        $this->assertSame('https://good.example', $preflight->header('Access-Control-Allow-Origin'));
        $this->assertStringContainsString('GET', (string) $preflight->header('Access-Control-Allow-Methods'));
        $this->assertSame('X-Foo', $preflight->header('Access-Control-Allow-Headers'));

        $simple = $app->dispatch($this->request('GET', '/api/x', ['Origin' => 'https://good.example']));
        $this->assertSame(200, $simple->status());
        $this->assertSame('https://good.example', $simple->header('Access-Control-Allow-Origin'));

        $disallowed = $app->dispatch($this->request('GET', '/api/x', ['Origin' => 'https://evil.example']));
        $this->assertSame(200, $disallowed->status());
        $this->assertNull($disallowed->header('Access-Control-Allow-Origin'));
    }
}
