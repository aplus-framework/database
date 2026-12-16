<?php
/*
 * This file is part of Aplus Framework Database Library.
 *
 * (c) Natan Felles <natanfelles@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace Tests\Database;

use Aplus\Database\Database;
use Aplus\Database\Debug\DatabaseCollector;
use Aplus\Database\Definition\AlterSchema;
use Aplus\Database\Definition\AlterTable;
use Aplus\Database\Definition\CreateSchema;
use Aplus\Database\Definition\CreateTable;
use Aplus\Database\Definition\DropSchema;
use Aplus\Database\Definition\DropTable;
use Aplus\Database\Manipulation\Delete;
use Aplus\Database\Manipulation\Insert;
use Aplus\Database\Manipulation\LoadData;
use Aplus\Database\Manipulation\Replace;
use Aplus\Database\Manipulation\Select;
use Aplus\Database\Manipulation\Update;
use Aplus\Database\Manipulation\With;
use Aplus\Database\PreparedStatement;
use Aplus\Database\Result\Result;
use Aplus\Log\Loggers\FileLogger;
use mysqli_sql_exception;

final class DatabaseTest extends TestCase
{
    /**
     * @return array{
     *      username: string,
     *      password: string,
     *      schema: string,
     *      host: string,
     *      port: int,
     * }
     */
    protected function getConfig() : array
    {
        return [
            'username' => (string) \getenv('DB_USERNAME'),
            'password' => (string) \getenv('DB_PASSWORD'),
            'schema' => (string) \getenv('DB_SCHEMA'),
            'host' => (string) \getenv('DB_HOST'),
            'port' => (int) \getenv('DB_PORT'),
        ];
    }

    public function testConnection() : void
    {
        $config = $this->getConfig();
        $database = new Database(
            $config['username'],
            $config['password'],
            $config['schema'],
            $config['host'],
            $config['port'],
        );
        self::assertInstanceOf(Database::class, $database);
    }

    public function testConnectionWithArray() : void
    {
        $database = new Database($this->getConfig());
        self::assertInstanceOf(Database::class, $database);
    }

    public function testPersistentConnection() : void
    {
        $config = $this->getConfig();
        $config['persistent'] = true;
        $database = new Database($config);
        self::assertInstanceOf(Database::class, $database);
    }

    public function testConnectionFail() : void
    {
        $config = $this->getConfig();
        $config['username'] = 'error-1';
        $this->expectException(mysqli_sql_exception::class);
        new Database($config);
    }

    public function testConnectionWithReportOff() : void
    {
        $config = $this->getConfig();
        $config['report'] = \MYSQLI_REPORT_OFF;
        $config['username'] = 'error-foo';
        $this->expectException(mysqli_sql_exception::class);
        new Database($config);
    }

    public function testConnectionFailWithLogger() : void
    {
        $file = \sys_get_temp_dir() . '/database.log';
        \touch($file);
        $logger = new FileLogger($file);
        $config = $this->getConfig();
        $config['username'] = 'error-1';
        try {
            new Database($config, logger: $logger);
        } catch (mysqli_sql_exception) {
            self::assertSame(
                "Database: Connection failed for 'error-1'@'{$config['host']}'",
                $logger->getLastLog()->message
            );
        }
        $config['failover'] = [
            [
                'username' => 'error-2',
            ],
        ];
        try {
            new Database($config, logger: $logger);
        } catch (mysqli_sql_exception) {
            self::assertSame(
                "Database: Connection failed for 'error-2'@'{$config['host']}' (failover: 0)",
                $logger->getLastLog()->message
            );
        }
    }

    public function testConnectionWithDebugCollector() : void
    {
        $collector = new DatabaseCollector();
        self::assertCount(0, $collector->getData());
        $database = new Database($this->getConfig(), collector: $collector);
        self::assertCount(2, $collector->getData());
        self::assertSame(
            "SET time_zone = '+00:00'",
            $database->getLastQuery()
        );
    }

    protected function mariadbHasSSL() : bool
    {
        $version = static::$database->getConnection()->get_server_info();
        $version = \explode('-', $version, 2)[0];
        return \version_compare($version, '11.4.0', '>=');
    }

    public function testConnectionWithSSL() : void
    {
        if (\getenv('DB_IMAGE') === 'mariadb' && !$this->mariadbHasSSL()) {
            $this->expectException(mysqli_sql_exception::class);
            $this->expectExceptionMessage('MySQL server has gone away');
        }
        $config = $this->getConfig();
        $config['ssl'] = [
            'enabled' => true,
        ];
        $database = new Database($config);
        self::assertInstanceOf(Database::class, $database);
        $this->cipherStatus($database);
    }

    protected function cipherStatus(Database $database) : void
    {
        $status = $database->query("SHOW STATUS LIKE 'ssl_cipher'")->fetchArray();
        if (\getenv('DB_IMAGE') === 'mysql') {
            self::assertSame([
                'Variable_name' => 'Ssl_cipher',
                'Value' => 'TLS_AES_128_GCM_SHA256',
            ], $status);
            return;
        }
        self::assertSame([
            'Variable_name' => 'Ssl_cipher',
            'Value' => 'TLS_AES_256_GCM_SHA384',
        ], $status);
    }

    public function testConnectionWithSSLNotVerified() : void
    {
        if (\getenv('DB_IMAGE') === 'mariadb' && !$this->mariadbHasSSL()) {
            $this->expectException(mysqli_sql_exception::class);
            $this->expectExceptionMessage('MySQL server has gone away');
        }
        $config = $this->getConfig();
        $config['ssl'] = [
            'enabled' => true,
            'verify' => false,
        ];
        $database = new Database($config);
        self::assertInstanceOf(Database::class, $database);
        $this->cipherStatus($database);
    }

    public function testConnectionWithFailover() : void
    {
        $config = $this->getConfig();
        $config['username'] = 'error-1';
        $config['failover'] = [
            [
                'username' => 'error-3',
                'password' => 'error-2',
            ],
            [
                'username' => (string) \getenv('DB_USERNAME'),
                'password' => (string) \getenv('DB_PASSWORD'),
            ],
        ];
        $database = new Database($config);
        self::assertInstanceOf(Database::class, $database);
    }

    public function testConnectionFailWithFailover() : void
    {
        $this->expectException(mysqli_sql_exception::class);
        $config = $this->getConfig();
        $config['username'] = 'error-1';
        $config['failover'] = [
            [
                'username' => 'error-3',
                'password' => 'error-2',
            ],
            [
                'password' => (string) \getenv('DB_PASSWORD'),
            ],
        ];
        new Database($config);
    }

    public function testGetConnection() : void
    {
        self::assertInstanceOf(
            \mysqli::class,
            static::$database->getConnection()
        );
    }

    /**
     * @runInSeparateProcess
     */
    public function testClose() : void
    {
        self::assertTrue(static::$database->close());
        self::assertTrue(static::$database->close());
    }

    public function testReconnect() : void
    {
        self::assertInstanceOf(Database::class, static::$database->reconnect());
    }

    public function testConfig() : void
    {
        self::assertSame(\getenv('DB_USERNAME'), static::$database->getConfig()['username']);
        self::assertSame('+00:00', static::$database->getConfig()['timezone']);
    }

    public function testOptions() : void
    {
        $this->createDummyData();
        $config = $this->getConfig();
        $database = new Database($config);
        self::assertSame(1, $database->query('SELECT `c1` FROM `t1` LIMIT 1')->fetch()->c1);
        $config['options'][\MYSQLI_OPT_INT_AND_FLOAT_NATIVE] = 0;
        $database = new Database($config);
        self::assertSame('1', $database->query('SELECT `c1` FROM `t1` LIMIT 1')->fetch()->c1);
    }

    public function testProtectIdentifier() : void
    {
        self::assertSame('*', static::$database->protectIdentifier('*'));
        self::assertSame('`foo`', static::$database->protectIdentifier('foo'));
        self::assertSame('```foo```', static::$database->protectIdentifier('`foo`'));
        self::assertSame('`foo ``bar`', static::$database->protectIdentifier('foo `bar'));
        self::assertSame('`foo`.`bar`', static::$database->protectIdentifier('foo.bar'));
        self::assertSame('`foo`.*', static::$database->protectIdentifier('foo.*'));
        self::assertSame('```foo```.*', static::$database->protectIdentifier('`foo`.*'));
        self::assertSame('`db`.`table`.*', static::$database->protectIdentifier('db.table.*'));
    }

    public function testQuote() : void
    {
        self::assertSame(0, static::$database->quote(0));
        self::assertSame(1, static::$database->quote(1));
        self::assertSame(-1, static::$database->quote(-1));
        self::assertSame(.0, static::$database->quote(.0));
        self::assertSame(1.1, static::$database->quote(1.1));
        self::assertSame(-1.1, static::$database->quote(-1.1));
        self::assertSame("'0'", static::$database->quote('0'));
        self::assertSame("'-1'", static::$database->quote('-1'));
        self::assertSame("'abc'", static::$database->quote('abc'));
        self::assertSame("'ab\\'c'", static::$database->quote("ab'c"));
        self::assertSame("'ab\\'cd\\'\\''", static::$database->quote("ab'cd''"));
        self::assertSame('\'ab\"cd\"\"\'', static::$database->quote('ab"cd""'));
        self::assertSame('NULL', static::$database->quote(null));
        self::assertSame('TRUE', static::$database->quote(true));
        self::assertSame('FALSE', static::$database->quote(false));
        $this->expectException(\TypeError::class);
        static::$database->quote([]); // @phpstan-ignore-line
    }

    public function testDefinitionInstances() : void
    {
        self::assertInstanceOf(CreateSchema::class, static::$database->createSchema());
        self::assertInstanceOf(DropSchema::class, static::$database->dropSchema());
        self::assertInstanceOf(AlterSchema::class, static::$database->alterSchema());
        self::assertInstanceOf(CreateTable::class, static::$database->createTable());
        self::assertInstanceOf(DropTable::class, static::$database->dropTable());
        self::assertInstanceOf(AlterTable::class, static::$database->alterTable());
    }

    public function testDefinitionInstancesWithParams() : void
    {
        self::assertInstanceOf(CreateSchema::class, static::$database->createSchema('foo'));
        self::assertInstanceOf(DropSchema::class, static::$database->dropSchema('foo'));
        self::assertInstanceOf(AlterSchema::class, static::$database->alterSchema('foo'));
        self::assertInstanceOf(CreateTable::class, static::$database->createTable('foo'));
        self::assertInstanceOf(DropTable::class, static::$database->dropTable('foo'));
        self::assertInstanceOf(AlterTable::class, static::$database->alterTable('foo'));
    }

    public function testManipulationInstances() : void
    {
        self::assertInstanceOf(Delete::class, static::$database->delete());
        self::assertInstanceOf(Insert::class, static::$database->insert());
        self::assertInstanceOf(LoadData::class, static::$database->loadData());
        self::assertInstanceOf(Replace::class, static::$database->replace());
        self::assertInstanceOf(Select::class, static::$database->select());
        self::assertInstanceOf(Update::class, static::$database->update());
        self::assertInstanceOf(With::class, static::$database->with());
    }

    public function testManipulationInstancesWithParams() : void
    {
        self::assertInstanceOf(Delete::class, static::$database->delete('foo'));
        self::assertInstanceOf(Insert::class, static::$database->insert('foo'));
        self::assertInstanceOf(LoadData::class, static::$database->loadData('foo'));
        self::assertInstanceOf(Replace::class, static::$database->replace('foo'));
        self::assertInstanceOf(Select::class, static::$database->select('foo'));
        self::assertInstanceOf(Update::class, static::$database->update('foo'));
        self::assertInstanceOf(With::class, static::$database->with());
    }

    public function testExec() : void
    {
        $this->createDummyData();
        self::assertSame(1, static::$database->exec(
            'INSERT INTO `t1` SET `c2` = "a"'
        ));
        self::assertSame(3, static::$database->exec(
            'INSERT INTO `t1` (`c2`) VALUES ("a"),("a"),("a")'
        ));
        self::assertSame(9, static::$database->exec('SELECT * FROM `t1`'));
    }

    public function testQuery() : void
    {
        $this->createDummyData();
        self::assertInstanceOf(Result::class, static::$database->query('SELECT * FROM `t1`'));
    }

    public function testQueryNoResult() : void
    {
        $this->createDummyData();
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Statement does not return result: INSERT INTO `t1` SET `c2` = "a"'
        );
        static::$database->query('INSERT INTO `t1` SET `c2` = "a"');
    }

    public function testPrepare() : void
    {
        self::assertInstanceOf(
            PreparedStatement::class,
            static::$database->prepare('SELECT * FROM `t1` WHERE `c1` = ?')
        );
        $this->expectException(mysqli_sql_exception::class);
        static::$database->prepare('FOO');
    }

    /**
     * @runInSeparateProcess
     */
    public function testPrepareRuntimeException() : void
    {
        \mysqli_report(\MYSQLI_REPORT_OFF);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Prepared statement failed: FOO');
        static::$database->prepare('FOO');
    }

    public function testInsertId() : void
    {
        $this->createDummyData();
        self::assertSame(1, static::$database->getInsertId());
        static::$database->exec(
            'INSERT INTO `t1` SET `c2` = "a"'
        );
        self::assertSame(6, static::$database->getInsertId());
        static::$database->exec(
            'INSERT INTO `t1` (`c2`) VALUES ("a"),("a"),("a")'
        );
        self::assertSame(7, static::$database->getInsertId());
        static::$database->exec(
            'INSERT INTO `t1` SET `c2` = "a"'
        );
        self::assertSame(10, static::$database->getInsertId());
    }

    public function testTransaction() : void
    {
        $this->createDummyData();
        static::$database->transaction(static function (Database $db) : void {
            $db->exec('INSERT INTO `t1` SET `c1` = 100, `c2` = "tr"');
        });
        self::assertSame(
            'tr',
            static::$database->query('SELECT `c2` FROM `t1` WHERE `c1` = 100')->fetch()->c2
        );
    }

    public function testTransactionInTransaction() : void
    {
        $this->createDummyData();
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Transaction already is active');
        static::$database->transaction(static function (Database $db) : void {
            $db->transaction(static function (Database $db) : void {
                $db->exec('INSERT INTO `t1` SET `c2` = "a"');
            });
        });
    }

    public function testTransactionRollback() : void
    {
        $this->createDummyData();
        self::assertSame(5, static::$database->exec('SELECT * FROM `t1`'));
        static::$database->transaction(static function (Database $db) : void {
            $db->exec('INSERT INTO `t1` SET `c2` = "a"');
            $db->exec('INSERT INTO `t1` SET `c2` = "a"');
        });
        self::assertSame(7, static::$database->exec('SELECT * FROM `t1`'));
        try {
            static::$database->transaction(static function (Database $db) : void {
                $db->exec('INSERT INTO `t1` SET `c2` = "a"');
                $db->exec('INSERT INTO `t1` SET `c2` = "a"');
                $db->exec('INSERT INTO `t1000` SET `c2` = "a"');
            });
        } catch (\Exception $exception) {
            $schema = \getenv('DB_SCHEMA');
            self::assertInstanceOf(mysqli_sql_exception::class, $exception);
            self::assertSame("Table '{$schema}.t1000' doesn't exist", $exception->getMessage());
        }
        self::assertSame(7, static::$database->exec('SELECT * FROM `t1`'));
    }

    public function testUse() : void
    {
        static::$database->use(\getenv('DB_SCHEMA')); // @phpstan-ignore-line
        $this->expectException(mysqli_sql_exception::class);
        $this->expectExceptionMessage("Unknown database 'Foo'");
        static::$database->use('Foo');
    }

    public function testErrors() : void
    {
        $this->resetDatabase();
        self::assertSame([], static::$database->getErrors());
        self::assertNull(static::$database->getError());
        try {
            static::$database->use('Bar');
        } catch (mysqli_sql_exception) {
            //
        }
        self::assertSame([
            [
                'errno' => 1049,
                'sqlstate' => '42000',
                'error' => "Unknown database 'Bar'",
            ],
        ], static::$database->getErrors());
        self::assertSame("Unknown database 'Bar'", static::$database->getError());
    }

    public function testWarnings() : void
    {
        self::assertSame(0, static::$database->getWarningsCount());
        self::assertFalse(static::$database->getWarnings());
    }

    public function testLastQuery() : void
    {
        $sql = 'SELECT COUNT(*) FROM `t1`';
        static::$database->query($sql);
        self::assertSame($sql, static::$database->getLastQuery());
        static::$database->exec($sql);
        self::assertSame($sql, static::$database->getLastQuery());
    }
}
