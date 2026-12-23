<?php

declare(strict_types=1);

namespace Slop\Tests;

use PHPUnit\Framework\TestCase;
use Slop\App;
use Slop\Request;
use Slop\Validator;

class ValidatorTest extends TestCase
{
    public function testValidDataPasses(): void
    {
        $errors = Validator::validate(
            ['email' => 'alan@example.com', 'age' => 40, 'role' => 'admin'],
            ['email' => 'required|email', 'age' => 'required|int|min:18', 'role' => 'in:admin,editor'],
        );

        $this->assertSame([], $errors);
    }

    public function testRequired(): void
    {
        $errors = Validator::validate(['email' => ''], ['email' => 'required']);
        $this->assertArrayHasKey('email', $errors);

        $errors = Validator::validate([], ['email' => 'required']);
        $this->assertArrayHasKey('email', $errors);

        // Not required when the field is absent.
        $this->assertSame([], Validator::validate([], ['email' => 'email']));
    }

    public function testEmail(): void
    {
        $this->assertArrayHasKey('email', Validator::validate(['email' => 'nope'], ['email' => 'email']));
        $this->assertSame([], Validator::validate(['email' => 'a@b.co'], ['email' => 'email']));
    }

    public function testIntAndNumeric(): void
    {
        $this->assertArrayHasKey('age', Validator::validate(['age' => '4.5'], ['age' => 'int']));
        $this->assertSame([], Validator::validate(['age' => '40'], ['age' => 'int']));
        $this->assertArrayHasKey('age', Validator::validate(['age' => 'abc'], ['age' => 'numeric']));
        $this->assertSame([], Validator::validate(['age' => '4.5'], ['age' => 'numeric']));
    }

    public function testMinMaxNumericAndString(): void
    {
        $this->assertArrayHasKey('age', Validator::validate(['age' => 17], ['age' => 'min:18']));
        $this->assertSame([], Validator::validate(['age' => 18], ['age' => 'min:18']));
        $this->assertArrayHasKey('age', Validator::validate(['age' => 99], ['age' => 'max:18']));

        // Strings measure length.
        $this->assertArrayHasKey('name', Validator::validate(['name' => 'ab'], ['name' => 'min:3']));
        $this->assertSame([], Validator::validate(['name' => 'abc'], ['name' => 'min:3']));
    }

    public function testIn(): void
    {
        $this->assertArrayHasKey('role', Validator::validate(['role' => 'root'], ['role' => 'in:admin,editor']));
        $this->assertSame([], Validator::validate(['role' => 'editor'], ['role' => 'in:admin,editor']));
    }

    public function testFirstErrorPerFieldWins(): void
    {
        $errors = Validator::validate(['email' => ''], ['email' => 'required|email']);
        $this->assertSame('The email field is required.', $errors['email']);
    }

    public function testUnknownRuleThrows(): void
    {
        $this->expectException(\RuntimeException::class);
        Validator::validate(['x' => 1], ['x' => 'nope']);
    }

    public function testAppValidateUsesRequestData(): void
    {
        $app = new App();
        $request = new Request('POST', '/signup', body: ['email' => 'bad']);

        $errors = $app->validate($request, ['email' => 'required|email']);
        $this->assertArrayHasKey('email', $errors);
    }
}
