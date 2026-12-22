<?php

declare(strict_types=1);

namespace Slop\Tests;

use PHPUnit\Framework\TestCase;
use Slop\Request;

class RequestTest extends TestCase
{
    public function testMethodOverrideFromPostField(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/users/1';
        $_POST = ['_method' => 'PUT', 'name' => 'x'];

        try {
            $request = Request::fromGlobals();
            $this->assertSame('PUT', $request->method());
            $this->assertSame('x', $request->input('name'));
            $this->assertSame('/users/1', $request->path());
        } finally {
            unset($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'], $_SERVER['CONTENT_TYPE']);
            $_POST = [];
        }
    }

    public function testFileCookieAndRawBodyAccessors(): void
    {
        $request = new Request(
            'POST',
            '/upload',
            files: ['avatar' => ['name' => 'a.png']],
            cookies: ['sid' => 'abc'],
            rawBody: 'raw-bytes',
        );

        $this->assertSame('a.png', $request->file('avatar')['name']);
        $this->assertNull($request->file('missing'));
        $this->assertSame(['avatar' => ['name' => 'a.png']], $request->files());
        $this->assertSame('abc', $request->cookie('sid'));
        $this->assertNull($request->cookie('missing'));
        $this->assertSame('raw-bytes', $request->rawBody());
    }
}
