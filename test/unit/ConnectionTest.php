<?php

declare(strict_types=1);

namespace PhpDbTest\Mysql;

use Exception;
use mysqli;
use Override;
use PhpDb\Adapter\Exception\InvalidArgumentException;
use PhpDb\Adapter\Exception\InvalidConnectionParametersException;
use PhpDb\Adapter\Exception\RuntimeException;
use PhpDb\Mysql\Connection;
use PhpDb\Mysql\Driver;
use PhpDb\Mysql\Result;
use PhpDb\Mysql\Statement;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TypeError;

use function str_repeat;

use const MYSQLI_CLIENT_SSL;
use const MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT;
use const MYSQLI_OPT_CONNECT_TIMEOUT;
use const MYSQLI_OPT_LOCAL_INFILE;

#[RequiresPhpExtension('mysqli')]
#[CoversMethod(Connection::class, 'setDriver')]
#[CoversMethod(Connection::class, 'connect')]
#[CoversMethod(Connection::class, 'execute')]
#[CoversMethod(Connection::class, 'rollback')]
#[CoversMethod(Connection::class, 'resolveCharset')]
#[CoversMethod(Connection::class, 'resolveDriverOptions')]
final class ConnectionTest extends TestCase
{
    // fake test-only credential, not a real secret
    // @mago-expect lint:no-literal-password
    private const string TEST_PASSWORD = '1234';

    protected Connection $connection;

    /** @return array<string, array{string}> */
    public static function invalidCharsetProvider(): array
    {
        return [
            'appended sql statement' => ['utf8mb4; SET NAMES gbk'],
            'trailing newline'       => ["utf8mb4\n"],
            'leading space'          => [' utf8mb4'],
            'trailing space'         => ['utf8mb4 '],
            'hyphen'                 => ['utf8-mb4'],
            'dot'                    => ['utf8.mb4'],
            'nul byte'               => ["utf8mb4\x00"],
            'non-ascii characters'   => ['ｕtf8mb4'],
            'longer than 64 chars'   => [str_repeat(
                string: 'a',
                times: 65,
            )],
        ];
    }

    /** @return array<string, array{string}> */
    public static function validCharsetProvider(): array
    {
        return [
            'utf8mb4'              => ['utf8mb4'],
            'uppercase'            => ['UTF8MB4'],
            'collation style name' => ['utf8mb4_0900_ai_ci'],
            'latin1'               => ['latin1'],
            'gbk'                  => ['gbk'],
        ];
    }

    #[Test]
    public function allValidDriverOptionsAreApplied(): void
    {
        $applied = [];

        $mysqli = $this->createMockMysqli(0);
        $mysqli->expects($this->exactly(2))
            ->method('options')
            ->willReturnCallback(static function (int $option, int|string $value) use (&$applied): bool {
                $applied[$option] = $value;

                return true;
            });

        /** @var Connection&MockObject $connection */
        $connection = $this->createMockConnection(
            $mysqli,
            [
                'hostname'       => 'localhost',
                'username'       => 'superuser',
                'password'       => self::TEST_PASSWORD,
                'database'       => 'main',
                'port'           => 123,
                'driver_options' => [
                    'MYSQLI_OPT_LOCAL_INFILE'    => 1,
                    'MYSQLI_OPT_CONNECT_TIMEOUT' => 5,
                ],
            ],
        );

        $connection->connect();

        static::assertSame(
            [MYSQLI_OPT_LOCAL_INFILE => 1, MYSQLI_OPT_CONNECT_TIMEOUT => 5],
            $applied,
        );
    }

    #[Test]
    public function booleanDriverOptionValueIsCastToInteger(): void
    {
        $mysqli = $this->createMockMysqli(0);
        $mysqli->expects($this->once())
            ->method('options')
            ->with(MYSQLI_OPT_LOCAL_INFILE, 1);

        /** @var Connection&MockObject $connection */
        $connection = $this->createMockConnection(
            $mysqli,
            [
                'hostname'       => 'localhost',
                'username'       => 'superuser',
                'password'       => self::TEST_PASSWORD,
                'database'       => 'main',
                'port'           => 123,
                'driver_options' => ['MYSQLI_OPT_LOCAL_INFILE' => true],
            ],
        );

        $connection->connect();
    }

    #[Test]
    public function connectionFails(): void
    {
        $mysqli = $this->getMockBuilder(mysqli::class)->getMock();
        $mysqli->expects($this->once())
            ->method('real_connect')
            ->willThrowException(new Exception('simulated connection failure'));

        $connection = $this->createMockConnection($mysqli, []);

        $this->expectException(TypeError::class);
        $this->expectExceptionMessage(
            'Exception::__construct(): Argument #1 ($message) must be of type string, null given',
        );
        $connection->connect();
    }

    #[Test]
    public function driverOptionNameIsCaseInsensitive(): void
    {
        $mysqli = $this->createMockMysqli(0);
        $mysqli->expects($this->once())
            ->method('options')
            ->with(MYSQLI_OPT_LOCAL_INFILE, 1);

        /** @var Connection&MockObject $connection */
        $connection = $this->createMockConnection(
            $mysqli,
            [
                'hostname'       => 'localhost',
                'username'       => 'superuser',
                'password'       => self::TEST_PASSWORD,
                'database'       => 'main',
                'port'           => 123,
                'driver_options' => ['mysqli_opt_local_infile' => 1],
            ],
        );

        $connection->connect();
    }

    #[Test]
    public function driverOptionNameResolvingToNonIntegerConstantIsIgnored(): void
    {
        $mysqli = $this->createMockMysqli(0);
        $mysqli->expects($this->never())->method('options');

        /** @var Connection&MockObject $connection */
        $connection = $this->createMockConnection(
            $mysqli,
            [
                'hostname'       => 'localhost',
                'username'       => 'superuser',
                'password'       => self::TEST_PASSWORD,
                'database'       => 'main',
                'port'           => 123,
                'driver_options' => ['PHP_VERSION' => 1],
            ],
        );

        $connection->connect();
    }

    #[Test]
    public function driverOptionsNotAnArrayThrows(): void
    {
        $connection = new Connection(['driver_options' => 'not-an-array']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The driver_options connection parameter must be an array');

        $connection->connect();
    }

    #[Test]
    public function driverOptionWithUnsupportedValueTypeIsIgnored(): void
    {
        $mysqli = $this->createMockMysqli(0);
        $mysqli->expects($this->never())->method('options');

        /** @var Connection&MockObject $connection */
        $connection = $this->createMockConnection(
            $mysqli,
            [
                'hostname'       => 'localhost',
                'username'       => 'superuser',
                'password'       => self::TEST_PASSWORD,
                'database'       => 'main',
                'port'           => 123,
                'driver_options' => ['MYSQLI_OPT_LOCAL_INFILE' => ['nested']],
            ],
        );

        $connection->connect();
    }

    #[Test]
    public function executeWithoutDriverThrows(): void
    {
        $mysqli = $this->createStub(mysqli::class);
        $mysqli->method('query')->willReturn(true);

        $connection = new Connection($mysqli);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cannot execute without a driver; call setDriver() first.');
        $connection->execute('SELECT 1');
    }

    #[Test]
    public function getConnectionParameters(): void
    {
        $this->connection->setConnectionParameters(['foo' => 'bar']);
        static::assertEquals(['foo' => 'bar'], $this->connection->getConnectionParameters());
    }

    #[Test]
    #[DataProvider('invalidCharsetProvider')]
    public function invalidCharsetIsRejectedBeforeConnecting(string $charset): void
    {
        $connection = $this->getMockBuilder(Connection::class)
            ->onlyMethods(['createResource'])
            ->setConstructorArgs([['charset' => $charset]])
            ->getMock();
        $connection->expects($this->never())->method('createResource');

        $this->expectException(InvalidConnectionParametersException::class);
        $this->expectExceptionMessage('The "charset" connection parameter contains invalid characters');

        $connection->connect();
    }

    #[Test]
    public function nonIntegerDriverOptionConstantDoesNotSkipLaterOptions(): void
    {
        $this->assertDriverOptionAfterIgnoredEntry(
            ['PHP_VERSION' => 1],
            'MYSQLI_OPT_LOCAL_INFILE',
            MYSQLI_OPT_LOCAL_INFILE,
        );
    }

    #[Test]
    public function nonSecureConnection(): void
    {
        $mysqli = $this->createMockMysqli(0);
        /** @var Connection&MockObject $connection */
        $connection = $this->createMockConnection(
            $mysqli,
            [
                'hostname' => 'localhost',
                'username' => 'superuser',
                'password' => self::TEST_PASSWORD,
                'database' => 'main',
                'port'     => 123,
            ],
        );

        $connection->connect();
    }

    #[Test]
    public function rollbackWithoutConnectionThrows(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Must be connected before you can rollback.');
        $this->connection->rollback();
    }

    #[Test]
    public function setConnectionParameters(): void
    {
        static::assertEquals($this->connection, $this->connection->setConnectionParameters([]));
    }

    #[Test]
    public function setDriver(): void
    {
        $driver = new Driver($this->connection, new Statement(), new Result());
        static::assertSame($this->connection, $this->connection->setDriver($driver));
    }

    #[Test]
    public function sslConnection(): void
    {
        $mysqli = $this->createMockMysqli(MYSQLI_CLIENT_SSL);
        /** @var Connection&MockObject $connection */
        $connection = $this->createMockConnection(
            $mysqli,
            [
                'hostname' => 'localhost',
                'username' => 'superuser',
                'password' => self::TEST_PASSWORD,
                'database' => 'main',
                'port'     => 123,
                'use_ssl'  => true,
            ],
        );

        $connection->connect();
    }

    #[Test]
    public function sslConnectionNoVerify(): void
    {
        $mysqli = $this->createMockMysqli(MYSQLI_CLIENT_SSL | MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT);
        /** @var Connection&MockObject $connection */
        $connection = $this->createMockConnection(
            $mysqli,
            [
                'hostname'       => 'localhost',
                'username'       => 'superuser',
                'password'       => self::TEST_PASSWORD,
                'database'       => 'main',
                'port'           => 123,
                'use_ssl'        => true,
                'driver_options' => [
                    MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT => true,
                ],
            ],
        );

        $connection->connect();
    }

    #[Test]
    public function sslConnectionPassesCertificateParameters(): void
    {
        $mysqli = $this->getMockBuilder(mysqli::class)->getMock();
        $mysqli->expects($this->once())
            ->method('ssl_set')
            ->with('client-key', 'client-cert', 'ca-cert', 'ca-path', 'cipher');
        $mysqli->expects($this->once())
            ->method('real_connect')
            ->with(
                $this->equalTo('localhost'),
                $this->equalTo('superuser'),
                $this->equalTo(self::TEST_PASSWORD),
                $this->equalTo('main'),
                $this->equalTo(123),
                $this->equalTo(''),
                $this->equalTo(MYSQLI_CLIENT_SSL),
            )
            ->willReturn(true);

        /** @var Connection&MockObject $connection */
        $connection = $this->createMockConnection(
            $mysqli,
            [
                'hostname'    => 'localhost',
                'username'    => 'superuser',
                'password'    => self::TEST_PASSWORD,
                'database'    => 'main',
                'port'        => 123,
                'use_ssl'     => true,
                'client_key'  => 'client-key',
                'client_cert' => 'client-cert',
                'ca_cert'     => 'ca-cert',
                'ca_path'     => 'ca-path',
                'cipher'      => 'cipher',
            ],
        );

        $connection->connect();
    }

    #[Test]
    public function undefinedDriverOptionNameDoesNotSkipLaterOptions(): void
    {
        $this->assertDriverOptionAfterIgnoredEntry(
            ['NOT_A_MYSQLI_OPTION' => 1],
            'MYSQLI_OPT_LOCAL_INFILE',
            MYSQLI_OPT_LOCAL_INFILE,
        );
    }

    #[Test]
    public function unsupportedDriverOptionValueDoesNotSkipLaterOptions(): void
    {
        $this->assertDriverOptionAfterIgnoredEntry(
            ['MYSQLI_OPT_LOCAL_INFILE' => ['nested']],
            'MYSQLI_OPT_CONNECT_TIMEOUT',
            MYSQLI_OPT_CONNECT_TIMEOUT,
        );
    }

    #[Test]
    #[DataProvider('validCharsetProvider')]
    public function validCharsetIsAppliedToTheConnection(string $charset): void
    {
        $mysqli = $this->createMockMysqli(0);
        $mysqli->expects($this->once())
            ->method('set_charset')
            ->with($charset);

        /** @var Connection&MockObject $connection */
        $connection = $this->createMockConnection(
            $mysqli,
            [
                'hostname' => 'localhost',
                'username' => 'superuser',
                'password' => self::TEST_PASSWORD,
                'database' => 'main',
                'port'     => 123,
                'charset'  => $charset,
            ],
        );

        $connection->connect();
    }

    /**
     * Create a mock connection
     *
     * @param MockObject $mysqli Mock mysqli object
     * @param array      $params Connection params
     */
    protected function createMockConnection(MockObject $mysqli, array $params): MockObject
    {
        $connection = $this->getMockBuilder(Connection::class)
            ->onlyMethods(['createResource'])
            ->setConstructorArgs([$params])
            ->getMock();
        $connection->expects($this->once())
            ->method('createResource')
            ->willReturn($mysqli);

        return $connection;
    }

    /**
     * Create a mock mysqli
     *
     * @param int $flags Expected flags to real_connect
     */
    protected function createMockMysqli(int $flags): MockObject
    {
        $mysqli = $this->getMockBuilder(mysqli::class)->getMock();
        $mysqli->expects($flags ? $this->once() : $this->never())
            ->method('ssl_set')
            ->with(
                $this->equalTo(''),
                $this->equalTo(''),
                $this->equalTo(''),
                $this->equalTo(''),
                $this->equalTo(''),
            );

        if (0 === $flags) {
            // Do not pass $flags argument if invalid flags provided
            $mysqli->expects($this->once())
                ->method('real_connect')
                ->with(
                    $this->equalTo('localhost'),
                    $this->equalTo('superuser'),
                    $this->equalTo('1234'),
                    $this->equalTo('main'),
                    $this->equalTo(123),
                    $this->equalTo(''),
                )
                ->willReturn(true);
            return $mysqli;
        }

        $mysqli->expects($this->once())
            ->method('real_connect')
            ->with(
                $this->equalTo('localhost'),
                $this->equalTo('superuser'),
                $this->equalTo('1234'),
                $this->equalTo('main'),
                $this->equalTo(123),
                $this->equalTo(''),
                $this->equalTo($flags),
            )
            ->willReturn(true);

        return $mysqli;
    }

    /**
     * Sets up the fixture, for example, opens a network connection.
     * This method is called before a test is executed.
     */
    #[Override]
    protected function setUp(): void
    {
        // if (! (bool) getenv('TESTS_PHPDB_ADAPTER_MYSQL')) {
        //     $this->markTestSkipped('Mysqli test disabled');
        // }
        $this->connection = new Connection([]);
    }

    /**
     * Tears down the fixture, for example, closes a network connection.
     * This method is called after a test is executed.
     */
    protected function tearDown(): void {}

    /**
     * Create a mock connection with an ignored driver_options entry ahead of a valid one,
     * asserting the valid option is still applied.
     */
    private function assertDriverOptionAfterIgnoredEntry(
        array $ignoredEntry,
        string $validOptionName,
        int $expectedOption,
    ): void {
        $mysqli = $this->createMockMysqli(0);
        $mysqli->expects($this->once())
            ->method('options')
            ->with($expectedOption, 1);

        /** @var Connection&MockObject $connection */
        $connection = $this->createMockConnection(
            $mysqli,
            [
                'hostname'       => 'localhost',
                'username'       => 'superuser',
                'password'       => self::TEST_PASSWORD,
                'database'       => 'main',
                'port'           => 123,
                'driver_options' => $ignoredEntry + [$validOptionName => 1],
            ],
        );

        $connection->connect();
    }
}
