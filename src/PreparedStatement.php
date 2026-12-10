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

use Aplus\Database\Result\Result;
use InvalidArgumentException;
use LogicException;
use mysqli_stmt;
use RuntimeException;

/**
 * Class PreparedStatement.
 *
 * @package database
 */
class PreparedStatement
{
    protected mysqli_stmt $statement;
    protected bool $sendingBlob = false;

    public function __construct(mysqli_stmt $statement)
    {
        $this->statement = $statement;
    }

    /**
     * Executes the prepared statement, returning a result set as a Result object.
     *
     * @param bool|float|int|string|null ...$params Parameters sent to the prepared statement
     *
     * @throws RuntimeException if it cannot obtain a result set from the prepared statement
     *
     * @return Result
     */
    public function query(bool | float | int | string | null ...$params) : Result
    {
        if ($this->sendingBlob) {
            throw new LogicException('Do not use query() while sendBlob() is active');
        }
        $this->bindParams($params);
        $this->statement->execute();
        $result = $this->statement->get_result();
        if ($result === false) {
            throw new RuntimeException('Failed while trying to obtain a result set from the prepared statement');
        }
        return new Result($result, true);
    }

    /**
     * Executes the prepared statement and return the number of affected rows.
     *
     * @param bool|float|int|string|null ...$params Parameters sent to the prepared statement
     *
     * @throws LogicException if pass params after sendBlob
     *
     * @return int|string The number of affected rows
     */
    public function exec(bool | float | int | string | null ...$params) : int | string
    {
        if ($this->sendingBlob && $params !== []) {
            throw new LogicException(
                'Do not pass parameters to exec() after sendBlob()'
            );
        }
        if (!$this->sendingBlob) {
            $this->bindParams($params);
        }
        try {
            $this->statement->execute();
            if ($this->statement->field_count) {
                $this->statement->free_result();
            }
            return $this->statement->affected_rows;
        } finally {
            $this->sendingBlob = false;
        }
    }

    /**
     * @param array|mixed[] $params Values types: bool, float, int, string or null
     */
    protected function bindParams(array $params) : void
    {
        if ($params === []) {
            return;
        }
        $types = '';
        foreach ($params as &$param) {
            $type = \get_debug_type($param);
            switch ($type) {
                case 'bool':
                    $types .= 'i';
                    $param = (int) $param;
                    break;
                case 'float':
                    $types .= 'd';
                    break;
                case 'int':
                    $types .= 'i';
                    break;
                case 'null':
                case 'string':
                    $types .= 's';
                    break;
                default:
                    throw new InvalidArgumentException(
                        'Invalid param data type: ' . $type
                    );
            }
        }
        unset($param);
        $this->statement->bind_param($types, ...$params);
    }

    /**
     * Sends data to the server in chunks.
     *
     * NOTE: This method allows you to send data using only a single parameter
     * for the prepared statement. If you need to use more than one parameter,
     * call the `prepare` method directly from the MySQLi connection instance.
     *
     * @param string $chunk The chunk to be sent
     *
     * @return bool True on success or false on failure
     */
    public function sendBlob(string $chunk) : bool
    {
        if (!$this->sendingBlob) {
            $this->sendingBlob = true;
            $null = null;
            $this->statement->bind_param('b', $null);
        }
        return $this->statement->send_long_data(0, $chunk);
    }
}
