<?php

declare(strict_types=1);

namespace Slop\Tests;

use PHPUnit\Framework\TestCase;
use Slop\App;
use Slop\Request;
use Slop\View;

class ViewTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/slop-view-test-' . uniqid();
        mkdir($this->dir);
        mkdir($this->dir . '/layouts');

        file_put_contents($this->dir . '/hello.php', '<p>Hello, <?= e($name) ?>!</p>');
        file_put_contents($this->dir . '/layouts/main.php', '<html><body><?= $content ?></body></html>');
        file_put_contents($this->dir . '/layouts/titled.php', '<t><?= e($title) ?>><?= $content ?></t>');
        file_put_contents($this->dir . '/nav.php', '<nav><?= e($title) ?></nav>');
        file_put_contents($this->dir . '/withnav.php', '<?= $this->partial("nav", ["title" => "Home"]) ?>');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/layouts/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir . '/layouts');
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    public function testRenderEscapesOutput(): void
    {
        $view = new View($this->dir, 'hello', ['name' => '<b>World</b>']);
        $this->assertSame('<p>Hello, &lt;b&gt;World&lt;/b&gt;!</p>', $view->render());
    }

    public function testRenderWithoutLayout(): void
    {
        $view = new View($this->dir, 'hello', ['name' => 'World']);
        $this->assertSame('<p>Hello, World!</p>', $view->render());
    }

    public function testLayoutWrapsContent(): void
    {
        $view = new View($this->dir, 'hello', ['name' => 'World'], 'layouts/main');
        $this->assertSame('<html><body><p>Hello, World!</p></body></html>', $view->render());
    }

    public function testLayoutReceivesTemplateData(): void
    {
        $view = new View($this->dir, 'hello', ['name' => 'W', 'title' => 'Hi'], 'layouts/titled');
        $this->assertSame('<t>Hi><p>Hello, W!</p></t>', $view->render());
    }

    public function testPartial(): void
    {
        $view = new View($this->dir, 'withnav');
        $this->assertSame('<nav>Home</nav>', $view->render());
    }

    public function testPhpSuffixIsOptional(): void
    {
        $view = new View($this->dir, 'hello.php', ['name' => 'X']);
        $this->assertSame('<p>Hello, X!</p>', $view->render());
    }

    public function testMissingTemplateThrows(): void
    {
        $this->expectException(\RuntimeException::class);
        (new View($this->dir, 'nope'))->render();
    }

    public function testTraversalInTemplateNameThrows(): void
    {
        $this->expectException(\RuntimeException::class);
        (new View($this->dir, '../secrets'))->render();
    }

    public function testAppDispatchesViewResult(): void
    {
        $app = new App();
        $app->setViewPath($this->dir);
        $app->get('/hi', fn () => $app->view('hello', ['name' => 'There']));

        $res = $app->dispatch(new Request('GET', '/hi'));
        $this->assertSame(200, $res->status());
        $this->assertStringContainsString('text/html', (string) $res->header('Content-Type'));
        $this->assertSame('<p>Hello, There!</p>', $res->body());
    }

    public function testViewWithoutPathThrows(): void
    {
        $app = new App();
        $this->expectException(\RuntimeException::class);
        $app->view('hello');
    }
}
