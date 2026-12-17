<?php declare(strict_types=1);
/*
 * This file is part of Aplus Framework Database Library.
 *
 * (c) Natan Felles <natanfelles@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace Tests\Database\Support;

class T1
{
    public int $c1;
    public string $c2;
    public mixed $foo;
    public mixed $bar;

    public function __construct(mixed $foo, mixed $bar)
    {
        $this->foo = $foo;
        $this->bar = $bar;
    }
}
