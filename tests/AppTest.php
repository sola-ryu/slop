<?php

declare(strict_types=1);

namespace Slop\Tests;

use PHPUnit\Framework\TestCase;
use Slop\App;
use Slop\Request;
use Slop\Response;

class AppTest extends TestCase
{
    private function request(string $method = 'GET', string $path = '/'): Request
    {
        return new Request($method, $path);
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

    public function testHandlerExceptionIs500(): void
    {
        $app = new App();
        $app->get('/boom', function () {
            throw new \RuntimeException('kaboom');
        });

        $res = $app->dispatch($this->request('GET', '/boom'));
        $this->assertSame(500, $res->status());
        $body = json_decode($res->body(), true);
        $this->assertSame('kaboom', $body['message']);
        $this->assertTrue($body['slop']);
    }
}
