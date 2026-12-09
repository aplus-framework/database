<?php declare(strict_types=1);
/*
 * This file is part of Aplus Framework Database Library.
 *
 * (c) Natan Felles <natanfelles@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace Aplus\Database;

/**
 * Class Statement.
 *
 * @package database
 */
abstract class Statement implements \Stringable
{
    protected Database $database;
    /**
     * SQL clauses and parts.
     *
     * @var array<string,mixed>
     */
    protected array $sql = [];

    /**
     * Statement constructor.
     *
     * @param Database $database
     */
    public function __construct(Database $database)
    {
        $this->database = $database;
    }

    public function __toString() : string
    {
        return $this->sql();
    }

    /**
     * Resets SQL clauses and parts.
     *
     * @param string|null $sql A part name or null to reset all
     *
     * @see Statement::$sql
     *
     * @return static
     */
    public function reset(?string $sql = null) : static
    {
        if ($sql === null) {
            $this->sql = [];
            return $this;
        }
        unset($this->sql[$sql]);
        return $this;
    }

    /**
     * Renders the SQL statement.
     *
     * @return string
     */
    abstract public function sql() : string;

    /**
     * Runs the SQL statement.
     *
     * @return mixed
     */
    abstract public function run() : mixed;

    /**
     * Get database character sets.
     *
     * @see https://mariadb.com/docs/server/reference/data-types/string-data-types/character-sets/supported-character-sets-and-collations#character-sets
     *
     * @return array<int,string>
     */
    protected function getCharsets() : array
    {
        return [
            'armscii8',
            'ascii',
            'big5',
            'binary',
            'cp1250',
            'cp1251',
            'cp1256',
            'cp1257',
            'cp850',
            'cp852',
            'cp866',
            'cp932',
            'dec8',
            'eucjpms',
            'euckr',
            'gb2312',
            'gbk',
            'geostd8',
            'greek',
            'hebrew',
            'hp8',
            'keybcs2',
            'koi8r',
            'koi8u',
            'latin1',
            'latin2',
            'latin5',
            'latin7',
            'macce',
            'macroman',
            'sjis',
            'swe7',
            'tis620',
            'ucs2',
            'ujis',
            'utf16',
            'utf16le',
            'utf32',
            'utf8',
            'utf8mb3',
            'utf8mb4',
        ];
    }
}
