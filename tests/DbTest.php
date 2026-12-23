<?php

declare(strict_types=1);

namespace Slop\Tests;

use PHPUnit\Framework\TestCase;
use Slop\Db;

class DbTest extends TestCase
{
    private Db $db;

    protected function setUp(): void
    {
        $this->db = Db::connect('sqlite::memory:');
        $this->db->pdo()->exec(
            'CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, age INTEGER, active INTEGER DEFAULT 1)'
        );
        $this->db->pdo()->exec(
            'CREATE TABLE posts (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, title TEXT NOT NULL)'
        );
        $this->db->insert('users', ['name' => 'alan', 'age' => 40, 'active' => 1]);
        $this->db->insert('users', ['name' => 'brin', 'age' => 41, 'active' => 0]);
        $this->db->insert('users', ['name' => 'celia', 'age' => 42, 'active' => 1]);
        $this->db->insert('posts', ['user_id' => 1, 'title' => 'first']);
        $this->db->insert('posts', ['user_id' => 1, 'title' => 'second']);
        $this->db->insert('posts', ['user_id' => 2, 'title' => 'third']);
    }

    public function testSelectWhereGet(): void
    {
        $rows = $this->db->select()->from('users')->where('active = ?', 1)->get();

        $this->assertCount(2, $rows);
        $this->assertSame('alan', $rows[0]['name']);
        $this->assertSame('celia', $rows[1]['name']);
    }

    public function testSelectSpecificColumns(): void
    {
        $rows = $this->db->select('name')->from('users')->where('id = ?', 1)->get();

        $this->assertSame([['name' => 'alan']], $rows);
    }

    public function testMultipleWheresAreAnded(): void
    {
        $rows = $this->db->select('name')->from('users')->where('active = ?', 1)->where('age > ?', 40)->get();

        $this->assertSame([['name' => 'celia']], $rows);
    }

    public function testFirstReturnsRowOrNull(): void
    {
        $first = $this->db->select()->from('users')->where('name = ?', 'brin')->first();
        $this->assertSame('brin', $first['name']);

        $this->assertNull($this->db->select()->from('users')->where('name = ?', 'zoe')->first());
    }

    public function testOrderByLimitOffset(): void
    {
        $rows = $this->db->select('name')->from('users')->orderBy('age DESC')->limit(2)->offset(1)->get();

        $this->assertSame([['name' => 'brin'], ['name' => 'alan']], $rows);
    }

    public function testCount(): void
    {
        $this->assertSame(3, $this->db->select()->from('users')->count());
        $this->assertSame(2, $this->db->select()->from('users')->where('active = ?', 1)->count());
    }

    public function testFirstDoesNotMutateBuilder(): void
    {
        $query = $this->db->select()->from('users');
        $query->first();

        $this->assertCount(3, $query->get(), "first()'s limit(1) must not stick");
    }

    public function testInsertUpdateDelete(): void
    {
        $id = $this->db->insert('users', ['name' => 'dana', 'age' => 43]);
        $this->assertSame(4, $id);

        $this->assertSame(1, $this->db->update('users', ['age' => 44], 'id = ?', [$id]));
        $this->assertSame(44, $this->db->select('age')->from('users')->where('id = ?', $id)->first()['age']);

        $this->assertSame(1, $this->db->delete('users', 'id = ?', [$id]));
        $this->assertSame(3, $this->db->select()->from('users')->count());
    }

    public function testTransactionCommits(): void
    {
        $this->db->tx(function (Db $db) {
            $db->insert('users', ['name' => 'erez', 'age' => 45]);
        });

        $this->assertSame(4, $this->db->select()->from('users')->count());
    }

    public function testTransactionRollsBackOnException(): void
    {
        try {
            $this->db->tx(function (Db $db) {
                $db->insert('users', ['name' => 'erez', 'age' => 45]);
                throw new \RuntimeException('boom');
            });
            $this->fail('exception should propagate');
        } catch (\RuntimeException) {
            // expected
        }

        $this->assertSame(3, $this->db->select()->from('users')->count());
    }

    public function testSelectWithoutFromThrows(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->db->select()->get();
    }

    public function testJoin(): void
    {
        $rows = $this->db->select('users.name', 'posts.title')
            ->from('users')
            ->join('posts', 'posts.user_id = users.id')
            ->orderBy('posts.id')
            ->get();

        $this->assertSame([
            ['name' => 'alan', 'title' => 'first'],
            ['name' => 'alan', 'title' => 'second'],
            ['name' => 'brin', 'title' => 'third'],
        ], $rows);
    }

    public function testLeftJoinKeepsRowsWithoutMatches(): void
    {
        $rows = $this->db->select('users.name', 'posts.title')
            ->from('users')
            ->leftJoin('posts', 'posts.user_id = users.id')
            ->orderBy('users.id')
            ->get();

        // alan has 2 posts, brin 1, celia 0 → 4 rows; celia's title is null.
        $this->assertCount(4, $rows);
        $this->assertSame('celia', $rows[3]['name']);
        $this->assertNull($rows[3]['title']);
    }

    public function testJoinCombinesWithWhere(): void
    {
        $rows = $this->db->select('users.name')
            ->from('users')
            ->join('posts', 'posts.user_id = users.id')
            ->where('posts.title = ?', 'second')
            ->get();

        $this->assertSame([['name' => 'alan']], $rows);
    }

    public function testMultipleJoins(): void
    {
        $rows = $this->db->select('users.name', 'posts.title')
            ->from('users')
            ->join('posts', 'posts.user_id = users.id')
            ->leftJoin('users AS u2', 'u2.id = posts.user_id')
            ->where('posts.title = ?', 'third')
            ->get();

        $this->assertSame([['name' => 'brin', 'title' => 'third']], $rows);
    }
}
