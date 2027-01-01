<?php

declare(strict_types=1);

namespace PhpDb\Mysql;

use Exception as GenericException;
use mysqli;
use mysqli_result;
use Override;
use PhpDb\Adapter\Driver\AbstractConnection;
use PhpDb\Adapter\Driver\ConnectionInterface;
use PhpDb\Adapter\Driver\DriverAwareInterface;
use PhpDb\Adapter\Driver\DriverInterface;
use PhpDb\Adapter\Driver\ResultInterface;
use PhpDb\Adapter\Exception;
use PhpDb\Adapter\Exception\InvalidArgumentException;
use PhpDb\Exception\ExceptionInterface as PhpDbExceptionInterface;

use function array_key_exists;
use function constant;
use function defined;
use function is_array;
use function is_bool;
use function is_int;
use function is_string;
use function strtoupper;

use const MYSQLI_CLIENT_SSL;
use const MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT;

/**
 * @api
 * @extends AbstractConnection<mysqli>
 *
 * @phpstan-type MysqliDriverOptionKey = MYSQLI_OPT_CONNECT_TIMEOUT|MYSQLI_INIT_COMMAND|MYSQLI_READ_DEFAULT_FILE|MYSQLI_READ_DEFAULT_GROUP|MYSQLI_SET_CHARSET_NAME|MYSQLI_OPT_LOCAL_INFILE|MYSQLI_OPT_READ_TIMEOUT|MYSQLI_OPT_SSL_VERIFY_SERVER_CERT|MYSQLI_SERVER_PUBLIC_KEY|MYSQLI_OPT_CAN_HANDLE_EXPIRED_PASSWORDS|MYSQLI_OPT_LOAD_DATA_LOCAL_DIR|MYSQLI_OPT_INT_AND_FLOAT_NATIVE|MYSQLI_OPT_NET_CMD_BUFFER_SIZE|MYSQLI_OPT_NET_READ_BUFFER_SIZE
 * @psalm-type MysqliDriverOptionKey = MYSQLI_OPT_CONNECT_TIMEOUT|MYSQLI_INIT_COMMAND|MYSQLI_READ_DEFAULT_FILE|MYSQLI_READ_DEFAULT_GROUP|MYSQLI_SET_CHARSET_NAME|MYSQLI_OPT_LOCAL_INFILE|MYSQLI_OPT_READ_TIMEOUT|MYSQLI_OPT_SSL_VERIFY_SERVER_CERT|MYSQLI_SERVER_PUBLIC_KEY|MYSQLI_OPT_CAN_HANDLE_EXPIRED_PASSWORDS|MYSQLI_OPT_LOAD_DATA_LOCAL_DIR|MYSQLI_OPT_INT_AND_FLOAT_NATIVE|MYSQLI_OPT_NET_CMD_BUFFER_SIZE|MYSQLI_OPT_NET_READ_BUFFER_SIZE
 * @type MysqliDriverOptionKey = MYSQLI_OPT_CONNECT_TIMEOUT|MYSQLI_INIT_COMMAND|MYSQLI_READ_DEFAULT_FILE|MYSQLI_READ_DEFAULT_GROUP|MYSQLI_SET_CHARSET_NAME|MYSQLI_OPT_LOCAL_INFILE|MYSQLI_OPT_READ_TIMEOUT|MYSQLI_OPT_SSL_VERIFY_SERVER_CERT|MYSQLI_SERVER_PUBLIC_KEY|MYSQLI_OPT_CAN_HANDLE_EXPIRED_PASSWORDS|MYSQLI_OPT_LOAD_DATA_LOCAL_DIR|MYSQLI_OPT_INT_AND_FLOAT_NATIVE|MYSQLI_OPT_NET_CMD_BUFFER_SIZE|MYSQLI_OPT_NET_READ_BUFFER_SIZE
 * @phpstan-type MysqliDriverOptions = array<MysqliDriverOptionKey, int|string>
 * @psalm-type MysqliDriverOptions = array<MysqliDriverOptionKey, int|string>
 * @type MysqliDriverOptions = array<MysqliDriverOptionKey, int|string>
 */
class Connection extends AbstractConnection implements DriverAwareInterface
{
    protected ?DriverInterface $driver = null;

    protected ?string $driverName = null;

    /**
     * Constructor
     *
     * @param array<string, mixed>|mysqli|null $connectionInfo
     * @throws InvalidArgumentException
     */
    public function __construct(
        array|mysqli|null $connectionInfo = null,
    ) {
        if (is_array($connectionInfo)) {
            $this->setConnectionParameters($connectionInfo);

            return;
        }

        if ($connectionInfo instanceof mysqli) {
            $this->setResource($connectionInfo);

            return;
        }
    }

    /**
     * @inheritDoc
     * @throws PhpDbExceptionInterface
     */
    #[Override]
    public function beginTransaction(): ConnectionInterface
    {
        $this->getConnectedResource()->autocommit(false);
        $this->inTransaction = true;

        return $this;
    }

    /**
     * @inheritDoc
     * @throws PhpDbExceptionInterface
     */
    #[Override]
    public function commit(): ConnectionInterface
    {
        $resource = $this->getConnectedResource();

        $resource->commit();
        $this->inTransaction = false;
        $resource->autocommit(true);

        return $this;
    }

    /**
     * @inheritDoc
     * @throws PhpDbExceptionInterface
     * @mago-expect lint:halstead
     */
    #[Override]
    public function connect(): ConnectionInterface
    {
        if ($this->resource instanceof mysqli) {
            return $this;
        }

        $p = $this->connectionParameters;

        // given a list of key names, test for existence in $p
        /** @var string[] $names */
        $findParameterValue = static function (array $names) use ($p): ?string {
            foreach ($names as $name) {
                if (null !== ($p[$name] ?? null)) {
                    return $p[$name];
                }
            }

            return null;
        };

        /** @var string|null $hostname */
        $hostname = $findParameterValue(['hostname', 'host']);
        $username = $findParameterValue(['username', 'user']);
        $password = $findParameterValue(['password', 'passwd', 'pw']);
        $database = $findParameterValue(['database', 'dbname', 'db', 'schema']);
        $port     = null === ($p['port'] ?? null) ? null : (int) $p['port'];
        /** @var string|null $socket */
        $socket = $p['socket'] ?? null;

        // phpcs:ignore WebimpressCodingStandard.NamingConventions.ValidVariableName.NotCamelCaps
        $useSSL     = $p['use_ssl'] ?? 0;
        $clientKey  = $p['client_key'] ?? '';
        $clientCert = $p['client_cert'] ?? '';
        $caCert     = $p['ca_cert'] ?? '';
        $caPath     = $p['ca_path'] ?? '';
        $cipher     = $p['cipher'] ?? '';

        $resource       = $this->createResource();
        $this->resource = $resource;

        foreach ($this->resolveDriverOptions($p) as $option => $value) {
            $resource->options($option, $value);
        }

        $flags = null;

        // phpcs:ignore WebimpressCodingStandard.NamingConventions.ValidVariableName.NotCamelCaps
        if ($useSSL && ! $socket) {
            // Even though mysqli docs are not quite clear on this, MYSQLI_CLIENT_SSL
            // needs to be set to make sure SSL is used. ssl_set can also cause it to
            // be implicitly set, but only when any of the parameters is non-empty.
            $flags = MYSQLI_CLIENT_SSL;
            $resource->ssl_set($clientKey, $clientCert, $caCert, $caPath, $cipher);
            //MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT is not valid option, needs to be set as flag
            if (
                null !== ($p['driver_options'][MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT] ?? null)
            ) {
                $flags |= MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT;
            }
        }

        try {
            null === $flags
                ? $resource->real_connect($hostname, $username, $password, $database, $port, $socket)
                : $resource->real_connect($hostname, $username, $password, $database, $port, $socket, $flags);
        } catch (GenericException) {
            throw new Exception\RuntimeException(
                'Connection error',
                $resource->connect_errno,
                new Exception\ErrorException($resource->connect_error, $resource->connect_errno),
            );
        }

        if ('' !== ($p['charset'] ?? '')) {
            $resource->set_charset($p['charset']);
        }

        return $this;
    }

    /** @inheritDoc */
    #[Override]
    public function disconnect(): ConnectionInterface
    {
        if ($this->resource instanceof mysqli) {
            $this->resource->close();
        }
        $this->resource = null;
        return $this;
    }

    /**
     * {@inheritDoc}
     * @throws PhpDbExceptionInterface
     */
    #[Override]
    public function execute(string $sql): ?ResultInterface
    {
        $resource = $this->getConnectedResource();

        $this->profiler?->profilerStart($sql);

        $resultResource = $resource->query($sql);

        $this->profiler?->profilerFinish();

        // if the returnValue is something other than a mysqli_result, bypass wrapping it
        if (false === $resultResource) {
            throw new Exception\InvalidQueryException($resource->error);
        }

        if (null === $this->driver) {
            throw new Exception\RuntimeException('Cannot execute without a driver; call setDriver() first.');
        }

        return $this->driver->createResult(true === $resultResource ? $resource : $resultResource);
    }

    /**
     * @inheritDoc
     * @throws PhpDbExceptionInterface
     */
    #[Override]
    public function getCurrentSchema(): string|false
    {
        $resource = $this->getConnectedResource();

        $result = $resource->query('SELECT DATABASE()');
        if (! $result instanceof mysqli_result) {
            throw new Exception\RuntimeException('Failed to query current schema');
        }

        $r = $result->fetch_row();
        // @codeCoverageIgnoreStart
        if (false === $r) {
            throw new Exception\RuntimeException($resource->error);
        }
        // @codeCoverageIgnoreEnd

        /** @var array{0: string|null}|null $r */
        if (null === $r || null === $r[0]) {
            return false;
        }

        return $r[0];
    }

    /** @inheritDoc */
    #[Override]
    public function getLastGeneratedValue(?string $name = null): string|int|false|null
    {
        /** @var mysqli $resource */
        $resource = $this->resource;

        return $resource->insert_id;
    }

    /** @inheritDoc */
    #[Override]
    public function isConnected(): bool
    {
        return $this->resource instanceof mysqli;
    }

    /**
     * @inheritDoc
     * @throws PhpDbExceptionInterface
     */
    #[Override]
    public function rollback(): ConnectionInterface
    {
        if (! $this->isConnected()) {
            throw new Exception\RuntimeException('Must be connected before you can rollback.');
        }

        if (! $this->inTransaction) {
            throw new Exception\RuntimeException('Must call beginTransaction() before you can rollback.');
        }

        $resource = $this->getConnectedResource();
        $resource->rollback();
        $resource->autocommit(true);
        $this->inTransaction = false;

        return $this;
    }

    #[Override]
    public function setDriver(DriverInterface $driver): DriverAwareInterface
    {
        $this->driver = $driver;

        return $this;
    }

    /**
     * Set resource
     *
     * @return $this Provides a fluent interface
     */
    public function setResource(mysqli $resource): static
    {
        $this->resource = $resource;

        return $this;
    }

    /**
     * Create a new mysqli resource
     *
     * todo(@tyrsson): why do we have this random method here?
     *
     * @return mysqli
     */
    protected function createResource(): mysqli
    {
        return new mysqli();
    }

    /**
     * Connect if needed and return the native handle.
     *
     * @throws PhpDbExceptionInterface
     */
    private function getConnectedResource(): mysqli
    {
        if (! $this->isConnected()) {
            $this->connect();
        }

        return $this->resource ?? throw new Exception\RuntimeException('Connecting did not produce a mysqli handle.');
    }

    /**
     * @param array<string, mixed> $p
     * @return MysqliDriverOptions
     * @throws InvalidArgumentException
     */
    private function resolveDriverOptions(array $p): array
    {
        if (! array_key_exists('driver_options', $p)) {
            return [];
        }

        if (! is_array($p['driver_options'])) {
            throw new InvalidArgumentException('The driver_options connection parameter must be an array');
        }

        $resolved = [];
        foreach ($p['driver_options'] as $option => $value) {
            if (is_string($option)) {
                $optionName = strtoupper($option);
                if (! defined($optionName)) {
                    continue;
                }
                $option = constant($optionName);
            }

            if (! is_int($option)) {
                continue;
            }

            if (is_bool($value)) {
                $value = (int) $value;
            }

            if (! is_int($value) && ! is_string($value)) {
                continue;
            }

            $resolved[$option] = $value;
        }

        return $resolved;
    }
}
