<?php

declare(strict_types=1);

namespace Slop\Tests;

use PHPUnit\Framework\TestCase;
use Slop\Session;

class SessionTest extends TestCase
{
    private Session $session;

    protected function setUp(): void
    {
        $this->session = new Session('SLOPTEST' . uniqid());
        $this->session->start();
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        $_SESSION = [];
    }

    public function testSetGetHasRemove(): void
    {
        $this->session->set('user', 'alan');
        $this->assertSame('alan', $this->session->get('user'));
        $this->assertTrue($this->session->has('user'));
        $this->assertNull($this->session->get('missing'));
        $this->assertFalse($this->session->has('missing'));

        $this->session->remove('user');
        $this->assertFalse($this->session->has('user'));
        $this->assertSame('fallback', $this->session->get('user', 'fallback'));
    }

    public function testFlashAgesIntoNextRequest(): void
    {
        // Request 1: queue a flash message.
        $this->session->setFlash('notice', 'saved!');
        $this->assertNull($this->session->getFlash('notice'), 'not readable in the same request');

        // Request 2: aging moves it into the readable slot, where it stays
        // readable for the rest of that request.
        $this->session->ageFlash();
        $this->assertSame('saved!', $this->session->getFlash('notice'));
        $this->assertSame('saved!', $this->session->getFlash('notice'));
    }

    public function testDestroyClearsSession(): void
    {
        $this->session->set('user', 'alan');
        $this->session->destroy();
        $this->assertSame([], $_SESSION);
    }
}
