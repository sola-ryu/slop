<?php

declare(strict_types=1);

namespace Slop\Tests;

use PHPUnit\Framework\TestCase;
use Slop\Config;

class ConfigTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/slop-config-test-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        // scandir, not glob: glob skips dotfiles like .env.
        foreach (scandir($this->dir) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                unlink($this->dir . '/' . $entry);
            }
        }
        rmdir($this->dir);
    }

    public function testDotGetAndDefault(): void
    {
        $config = new Config();
        $config->set('db.host', 'localhost');
        $config->set('db.port', 5432);

        $this->assertSame('localhost', $config->get('db.host'));
        $this->assertSame(5432, $config->get('db.port'));
        $this->assertNull($config->get('db.missing'));
        $this->assertSame('fallback', $config->get('db.missing', 'fallback'));
        $this->assertSame('fallback', $config->get('nope.deeply', 'fallback'));
    }

    public function testDirectoryLoadsAllFormatsAlphabetically(): void
    {
        file_put_contents($this->dir . '/b.json', json_encode(['from' => 'json', 'shared' => 'json']));
        file_put_contents($this->dir . '/a.php', "<?php return ['from' => 'php', 'shared' => 'php'];");
        file_put_contents($this->dir . '/c.ini', "from = ini\n");

        $config = new Config();
        $config->load($this->dir);

        // a.php < b.json < c.ini; the last one wins on overlap.
        $this->assertSame('ini', $config->get('from'));
        $this->assertSame('json', $config->get('shared'));
    }

    public function testSingleFileLoad(): void
    {
        file_put_contents($this->dir . '/app.php', "<?php return ['debug' => true];");

        $config = new Config();
        $config->load($this->dir . '/app.php');

        $this->assertTrue($config->get('debug'));
    }

    public function testMissingPathThrows(): void
    {
        $this->expectException(\RuntimeException::class);
        (new Config())->load($this->dir . '/nope');
    }

    public function testInvalidJsonThrows(): void
    {
        file_put_contents($this->dir . '/bad.json', '{not json');

        $this->expectException(\RuntimeException::class);
        (new Config())->load($this->dir);
    }

    public function testPhpFileMustReturnArray(): void
    {
        file_put_contents($this->dir . '/bad.php', "<?php return 'nope';");

        $this->expectException(\RuntimeException::class);
        (new Config())->load($this->dir);
    }

    public function testLoadEnvParsesKeysCommentsQuotesAndExport(): void
    {
        file_put_contents($this->dir . '/.env', <<<'ENV'
        # a comment
        PLAIN=slop

        QUOTED="hello world # not a comment"
        SINGLE='single quoted'
        export EXPORTED=yes
        TRAILING=value # inline comment
        NO_EQUALS_LINE_SKIPPED
        ENV);

        $config = new Config();
        $config->loadEnv($this->dir . '/.env');

        $this->assertSame('slop', $config->get('PLAIN'));
        $this->assertSame('hello world # not a comment', $config->get('QUOTED'));
        $this->assertSame('single quoted', $config->get('SINGLE'));
        $this->assertSame('yes', $config->get('EXPORTED'));
        $this->assertSame('value', $config->get('TRAILING'));
        $this->assertNull($config->get('NO_EQUALS_LINE_SKIPPED'));
    }

    public function testLoadEnvCastsBooleansAndNull(): void
    {
        file_put_contents($this->dir . '/.env', "A=true\nB=false\nC=null\nD=42\n");

        $config = new Config();
        $config->loadEnv($this->dir . '/.env');

        $this->assertTrue($config->get('A'));
        $this->assertFalse($config->get('B'));
        $this->assertNull($config->get('C'));
        $this->assertSame('42', $config->get('D'), 'numbers stay strings');
    }

    public function testLoadEnvOverridesEarlierLoads(): void
    {
        file_put_contents($this->dir . '/app.php', "<?php return ['debug' => false];");
        file_put_contents($this->dir . '/.env', "debug=true\n");

        $config = new Config();
        $config->load($this->dir . '/app.php');
        $config->loadEnv($this->dir . '/.env');

        $this->assertTrue($config->get('debug'));
    }

    public function testLoadEnvMissingThrows(): void
    {
        $this->expectException(\RuntimeException::class);
        (new Config())->loadEnv($this->dir . '/.env');
    }
}
