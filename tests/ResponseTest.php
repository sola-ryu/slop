<?php

declare(strict_types=1);

namespace Slop\Tests;

use PHPUnit\Framework\TestCase;
use Slop\Response;

class ResponseTest extends TestCase
{
    public function testRedirectDefaultsTo302(): void
    {
        $res = Response::redirect('/login');
        $this->assertSame(302, $res->status());
        $this->assertSame('/login', $res->header('Location'));
    }

    public function testRedirectPermanent(): void
    {
        $res = Response::redirect('/new-home', 301);
        $this->assertSame(301, $res->status());
        $this->assertSame('/new-home', $res->header('Location'));
    }

    public function testCookieWithOptions(): void
    {
        $res = Response::text('ok')->withCookie('sid', 'abc 123', [
            'path' => '/',
            'httponly' => true,
            'secure' => true,
            'samesite' => 'Lax',
            'max-age' => 3600,
        ]);

        $cookie = $res->header('Set-Cookie');
        $this->assertIsString($cookie);
        $this->assertStringContainsString('sid=abc+123', $cookie);
        $this->assertStringContainsString('Path=/', $cookie);
        $this->assertStringContainsString('HttpOnly', $cookie);
        $this->assertStringContainsString('Secure', $cookie);
        $this->assertStringContainsString('SameSite=Lax', $cookie);
        $this->assertStringContainsString('Max-Age=3600', $cookie);
    }

    public function testMultipleCookiesAccumulate(): void
    {
        $res = Response::text('ok')
            ->withCookie('a', '1')
            ->withCookie('b', '2');

        $cookies = $res->header('Set-Cookie');
        $this->assertIsArray($cookies);
        $this->assertCount(2, $cookies);
        $this->assertStringContainsString('a=1', $cookies[0]);
        $this->assertStringContainsString('b=2', $cookies[1]);
    }
}
