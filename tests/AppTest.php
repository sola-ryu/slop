<?php

declare(strict_types=1);

namespace Slop\Tests;

use PHPUnit\Framework\TestCase;
use Slop\App;
use Slop\Request;
use Slop\Response;

class AppTest extends TestCase
{
    private function request(string $method = 'GET', string $path = '/', array $headers = []): Request
    {
        return new Request($method, $path, headers: $headers);
    }

    public function testArrayResultBecomesJson(): void
    {
        $app = new App();
        $app->get('/x', fn () => ['a' => 1]);

        $res = $app->dispatch($this->request('GET', '/x'));
        $this->assertSame(200, $res->status());
        $this->assertSame('application/json', $res->header('Content-Type'));
        $this->assertSame(['a' => 1], json_decode($res->body(), true));
    }

    public function testStringResultBecomesHtml(): void
    {
        $app = new App();
        $app->get('/x', fn () => 'hello');

        $res = $app->dispatch($this->request('GET', '/x'));
        $this->assertSame(200, $res->status());
        $this->assertSame('hello', $res->body());
        $this->assertStringContainsString('text/html', (string) $res->header('Content-Type'));
    }

    public function testResponseResultPassesThrough(): void
    {
        $app = new App();
        $app->get('/x', fn () => Response::text('raw', 201));

        $res = $app->dispatch($this->request('GET', '/x'));
        $this->assertSame(201, $res->status());
        $this->assertSame('raw', $res->body());
    }

    public function testRouteParamsArePassedToHandler(): void
    {
        $app = new App();
        $app->get('/hello/{name}', fn (Request $request, string $name) => ['name' => $name]);

        $res = $app->dispatch($this->request('GET', '/hello/World'));
        $this->assertSame(['name' => 'World'], json_decode($res->body(), true));
    }

    public function testAnyRegistersAllMethods(): void
    {
        $app = new App();
        $app->any('/x', fn () => 'ok');

        foreach (['GET', 'POST', 'PUT', 'DELETE', 'PATCH'] as $method) {
            $this->assertSame(200, $app->dispatch($this->request($method, '/x'))->status());
        }
    }

    public function testUnknownRouteIs404(): void
    {
        $app = new App();

        $res = $app->dispatch($this->request('GET', '/nope'));
        $this->assertSame(404, $res->status());
        $body = json_decode($res->body(), true);
        $this->assertSame('Not Found', $body['error']);
        $this->assertTrue($body['slop']);
    }

    public function testHandlerExceptionIs500WithoutLeakInProduction(): void
    {
        $app = new App();
        $app->get('/boom', function () {
            throw new \RuntimeException('kaboom');
        });

        $res = $app->dispatch($this->request('GET', '/boom'));
        $this->assertSame(500, $res->status());
        $body = json_decode($res->body(), true);
        $this->assertSame('Internal Server Error', $body['error']);
        $this->assertArrayNotHasKey('message', $body);
        $this->assertTrue($body['slop']);
    }

    public function testDebugModeIncludesExceptionDetails(): void
    {
        $app = new App();
        $app->config()->set('debug', true);
        $app->get('/boom', function () {
            throw new \RuntimeException('kaboom');
        });

        $res = $app->dispatch($this->request('GET', '/boom'));
        $body = json_decode($res->body(), true);
        $this->assertSame('kaboom', $body['message']);
        $this->assertSame('RuntimeException', $body['exception']);
        $this->assertArrayHasKey('trace', $body);
    }

    public function testDebugModeRendersHtmlPageForBrowsers(): void
    {
        $app = new App();
        $app->config()->set('debug', true);
        $app->get('/boom', function () {
            throw new \RuntimeException('kaboom');
        });

        $res = $app->dispatch($this->request('GET', '/boom', ['Accept' => 'text/html']));
        $this->assertSame(500, $res->status());
        $this->assertStringContainsString('text/html', (string) $res->header('Content-Type'));
        $this->assertStringContainsString('RuntimeException', $res->body());
        $this->assertStringContainsString('kaboom', $res->body());
        $this->assertStringContainsString('<pre>', $res->body());
    }

    public function testProductionNeverLeaksExceptionDetails(): void
    {
        $app = new App();
        $app->get('/boom', function () {
            throw new \RuntimeException('kaboom');
        });

        $res = $app->dispatch($this->request('GET', '/boom', ['Accept' => 'text/html']));
        $this->assertStringNotContainsString('kaboom', $res->body());
    }

    public function testHttpExceptionRendersOwnStatus(): void
    {
        $app = new App();
        $app->get('/forbidden', function () {
            throw new \Slop\HttpException('Nope', 403);
        });

        $res = $app->dispatch($this->request('GET', '/forbidden'));
        $this->assertSame(403, $res->status());
        $body = json_decode($res->body(), true);
        $this->assertSame('Nope', $body['error']);
    }

    public function testGroupPrefixesRoutes(): void
    {
        $app = new App();
        $app->group('/api', function (App $app) {
            $app->get('/users', fn () => ['ok' => true]);
            $app->group('/v1', function (App $app) {
                $app->get('/ping', fn () => 'pong');
            });
        });

        $this->assertSame(200, $app->dispatch($this->request('GET', '/api/users'))->status());
        $this->assertSame(200, $app->dispatch($this->request('GET', '/api/v1/ping'))->status());
        $this->assertSame(404, $app->dispatch($this->request('GET', '/users'))->status());
    }

    public function testNamedRouteUrlGeneration(): void
    {
        $app = new App();
        $app->get('/hello/{name}', fn () => 'x', 'hello');

        $this->assertSame('/hello/World', $app->url('hello', ['name' => 'World']));
    }

    public function testMethodNotAllowed(): void
    {
        $app = new App();
        $app->get('/x', fn () => 'x');

        $res = $app->dispatch($this->request('POST', '/x'));
        $this->assertSame(405, $res->status());
        $this->assertSame('GET', $res->header('Allow'));
    }

    public function testHeadFallsBackToGetWithoutBody(): void
    {
        $app = new App();
        $app->get('/x', fn () => 'hello');

        $res = $app->dispatch($this->request('HEAD', '/x'));
        $this->assertSame(200, $res->status());
        $this->assertSame('', $res->body());
        $this->assertStringContainsString('text/html', (string) $res->header('Content-Type'));
    }

    public function testWildcardRouteReceivesTail(): void
    {
        $app = new App();
        $app->get('/files/{...}', fn (Request $request, string $tail) => ['tail' => $tail]);

        $res = $app->dispatch($this->request('GET', '/files/a/b.txt'));
        $this->assertSame(['tail' => 'a/b.txt'], json_decode($res->body(), true));
    }
}
