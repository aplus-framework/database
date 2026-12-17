<?php declare(strict_types=1);
/*
 * This file is part of Aplus Framework Database Library.
 *
 * (c) Natan Felles <natanfelles@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace Tests\Database\Result;

use Aplus\Database\Result\Result;
use LogicException;
use RuntimeException;
use stdClass;
use Tests\Database\Support\T1;
use Tests\Database\Support\T2;
use Tests\Database\TestCase;
use ValueError;

/**
 * @runTestsInSeparateProcesses
 */
final class ResultTest extends TestCase
{
    protected ?Result $result;

    protected function setUp() : void
    {
        parent::setUp();
        $this->createDummyData();
        $this->result = static::$database->query('SELECT * FROM `t1`');
    }

    protected function tearDown() : void
    {
        parent::tearDown();
        $this->dropDummyData();
    }

    public function testFree() : void
    {
        self::assertFalse($this->result->isFree());
        $this->result->free();
        self::assertTrue($this->result->isFree());
    }

    public function testFreeOnDestructor() : void
    {
        self::assertFalse($this->result->isFree());
        $this->result = null;
    }

    public function testIsAlreadyFree() : void
    {
        self::assertFalse($this->result->isFree());
        $this->result->free();
        self::assertTrue($this->result->isFree());
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Result is already free');
        $this->result->free();
    }

    public function testIsBuffered() : void
    {
        self::assertTrue($this->result->isBuffered());
    }

    public function testIsNotBuffered() : void
    {
        $result = static::$database->query('SELECT * FROM `t1`', false);
        self::assertFalse($result->isBuffered());
    }

    public function testMoveCursorOnUnbufferedResults() : void
    {
        $result = static::$database->query('SELECT * FROM `t1`', false);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Cursor cannot be moved on unbuffered results');
        $result->moveCursor(0);
    }

    public function testFetchOnUnbufferedResults() : void
    {
        $result = static::$database->query('SELECT * FROM `t1`', false);
        $row = $result->fetch();
        self::assertSame(1, $row->c1);
        $row = $result->fetch();
        self::assertSame(2, $row->c1);
    }

    public function testMoveCursorWithValueError() : void
    {
        $this->expectException(ValueError::class);
        $this->expectExceptionMessage(
            'mysqli_result::data_seek(): Argument #1 ($offset) must be greater than or equal to 0'
        );
        $this->result->moveCursor(-1);
    }

    public function testMoveCursor() : void
    {
        $this->result->moveCursor(1);
        $this->result->moveCursor(0);
        $this->result->moveCursor(3);
        $this->result->moveCursor(2);
        $this->result->moveCursor(4);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cursor cannot be moved to offset 5');
        $this->result->moveCursor(5);
    }

    public function testFetchClass() : void
    {
        $row = $this->result->fetch();
        self::assertInstanceOf(stdClass::class, $row);
        self::assertSame(1, $row->c1);
        self::assertSame('a', $row->c2);
        $this->result->setFetchClass(T1::class, 'foo', 'bar');
        $row = $this->result->fetch();
        self::assertInstanceOf(T1::class, $row);
        self::assertSame(2, $row->c1);
        self::assertSame('b', $row->c2);
        self::assertSame('foo', $row->foo);
        self::assertSame('bar', $row->bar);
        $row = $this->result->fetch();
        self::assertInstanceOf(T1::class, $row);
        self::assertSame(3, $row->c1);
        self::assertSame('c', $row->c2);
        self::assertSame('foo', $row->foo);
        self::assertSame('bar', $row->bar);
        $this->result->setFetchClass(T2::class, 'foo', 'bar');
        $row = $this->result->fetch();
        self::assertInstanceOf(T2::class, $row);
        self::assertSame('4', $row->c1);
        self::assertSame('T2:d', $row->c2);
        self::assertSame('foo', $row->foo);
        self::assertSame('bar', $row->bar);
        $row = $this->result->fetch(T1::class, 'x', 'y');
        self::assertInstanceOf(T1::class, $row);
        self::assertSame(5, $row->c1);
        self::assertSame('e', $row->c2);
        self::assertSame('x', $row->foo);
        self::assertSame('y', $row->bar);
    }

    public function testFetch() : void
    {
        $row = $this->result->fetch();
        self::assertSame(1, $row->c1);
        $row = $this->result->fetch();
        self::assertSame(2, $row->c1);
        $row = $this->result->fetch(T2::class);
        self::assertSame('3', $row->c1);
        self::assertSame('foo', $row->foo);
        $row = $this->result->fetch(T2::class, 'Foo');
        self::assertSame('4', $row->c1);
        self::assertSame('Foo', $row->foo);
    }

    public function testFetchAll() : void
    {
        $data = $this->result->fetchAll();
        self::assertSame(1, $data[0]->c1);
        self::assertSame(2, $data[1]->c1);
        $data = $this->result->fetchAll();
        self::assertSame([], $data);
    }

    public function testFetchAllWithParams() : void
    {
        $data = $this->result->fetchAll(T2::class, 'x');
        self::assertSame('1', $data[0]->c1);
        self::assertSame('2', $data[1]->c1);
        self::assertSame('x', $data[2]->foo);
        $data = $this->result->fetchAll(T2::class, 'x');
        self::assertSame([], $data);
    }

    public function testFetchRow() : void
    {
        $row = $this->result->fetchRow(0);
        self::assertSame(1, $row->c1);
        $row = $this->result->fetchRow(1);
        self::assertSame(2, $row->c1);
        $row = $this->result->fetchRow(2, T2::class);
        self::assertSame('3', $row->c1);
        self::assertSame('foo', $row->foo);
        $row = $this->result->fetchRow(0);
        self::assertSame(1, $row->c1);
        $row = $this->result->fetchRow(1);
        self::assertSame(2, $row->c1);
        $row = $this->result->fetchRow(2, T2::class);
        self::assertSame('3', $row->c1);
        self::assertSame('foo', $row->foo);
    }

    public function testFetchArray() : void
    {
        $row = $this->result->fetchArray();
        self::assertSame(1, $row['c1']);
        $row = $this->result->fetchArray();
        self::assertSame(2, $row['c1']);
    }

    public function testFetchArrayAll() : void
    {
        $data = $this->result->fetchArrayAll();
        self::assertSame(1, $data[0]['c1']);
        self::assertSame(2, $data[1]['c1']);
        $data = $this->result->fetchArrayAll();
        self::assertSame([], $data);
    }

    public function testFetchArrayRow() : void
    {
        $row = $this->result->fetchArrayRow(0);
        self::assertSame(1, $row['c1']);
        $row = $this->result->fetchArrayRow(1);
        self::assertSame(2, $row['c1']);
        $row = $this->result->fetchArrayRow(4);
        self::assertSame(5, $row['c1']);
        $row = $this->result->fetchArrayRow(0);
        self::assertSame(1, $row['c1']);
    }

    public function testNumRows() : void
    {
        self::assertSame(5, $this->result->numRows());
    }

    public function testFetchFields() : void
    {
        $fields = $this->result->fetchFields();
        self::assertSame('t1', $fields[0]->table);
        self::assertSame('c1', $fields[0]->name);
        self::assertSame('t1', $fields[1]->table);
        self::assertSame('c2', $fields[1]->name);
    }

    /**
     * @dataProvider checkIsFreeProvider
     *
     * @param string $method
     * @param array<mixed> $params
     *
     * @return void
     */
    public function testCheckIsFree(string $method, array $params = []) : void
    {
        $this->result->{$method}(...$params);
        $this->result->free();
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Result is already free');
        $this->result->{$method}(...$params);
    }

    /**
     * @return array<array<mixed>>
     */
    public static function checkIsFreeProvider() : array
    {
        return [
            ['moveCursor', [0]],
            ['fetch'],
            ['fetchAll'],
            ['fetchRow', [0]],
            ['fetchArray'],
            ['fetchArrayAll'],
            ['fetchArrayRow', [0]],
            ['numRows'],
            ['fetchFields'],
        ];
    }
}
