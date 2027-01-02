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
use function preg_match;
use function strtoupper;

use const MYSQLI_CLIENT_SSL;
use const MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT;
use const MYSQLI_INIT_COMMAND;
use const MYSQLI_OPT_CAN_HANDLE_EXPIRED_PASSWORDS;
use const MYSQLI_OPT_CONNECT_TIMEOUT;
use const MYSQLI_OPT_INT_AND_FLOAT_NATIVE;
use const MYSQLI_OPT_LOAD_DATA_LOCAL_DIR;
use const MYSQLI_OPT_LOCAL_INFILE;
use const MYSQLI_OPT_NET_CMD_BUFFER_SIZE;
use const MYSQLI_OPT_NET_READ_BUFFER_SIZE;
use const MYSQLI_OPT_READ_TIMEOUT;
use const MYSQLI_OPT_SSL_VERIFY_SERVER_CERT;
use const MYSQLI_READ_DEFAULT_FILE;
use const MYSQLI_READ_DEFAULT_GROUP;
use const MYSQLI_SERVER_PUBLIC_KEY;
use const MYSQLI_SET_CHARSET_NAME;

/**
 * @api
 * @extends AbstractConnection<mysqli>
 *
 * @phpstan-type MysqliDriverOptionKey = MYSQLI_OPT_CONNECT_TIMEOUT|MYSQLI_INIT_COMMAND|MYSQLI_READ_DEFAULT_FILE|MYSQLI_READ_DEFAULT_GROUP|MYSQLI_SET_CHARSET_NAME|MYSQLI_OPT_LOCAL_INFILE|MYSQLI_OPT_READ_TIMEOUT|MYSQLI_OPT_SSL_VERIFY_SERVER_CERT|MYSQLI_SERVER_PUBLIC_KEY|MYSQLI_OPT_CAN_HANDLE_EXPIRED_PASSWORDS|MYSQLI_OPT_LOAD_DATA_LOCAL_DIR|MYSQLI_OPT_INT_AND_FLOAT_NATIVE|MYSQLI_OPT_NET_CMD_BUFFER_SIZE|MYSQLI_OPT_NET_READ_BUFFER_SIZE
 * @psalm-type MysqliDriverOptionKey = MYSQLI_OPT_CONNECT_TIMEOUT|MYSQLI_INIT_COMMAND|MYSQLI_READ_DEFAULT_FILE|MYSQLI_READ_DEFAULT_GROUP|MYSQLI_SET_CHARSET_NAME|MYSQLI_OPT_LOCAL_INFILE|MYSQLI_OPT_READ_TIMEOUT|MYSQLI_OPT_SSL_VERIFY_SERVER_CERT|MYSQLI_SERVER_PUBLIC_KEY|MYSQLI_OPT_CAN_HANDLE_EXPIRED_PASSWORDS|MYSQLI_OPT_LOAD_DATA_LOCAL_DIR|MYSQLI_OPT_INT_AND_FLOAT_NATIVE|MYSQLI_OPT_NET_CMD_BUFFER_SIZE|MYSQLI_OPT_NET_READ_BUFFER_SIZE
 * @type MysqliDriverOptionKey = MYSQLI_OPT_*|MYSQLI_INIT_COMMAND|MYSQLI_READ_DEFAULT_FILE|MYSQLI_READ_DEFAULT_GROUP|MYSQLI_SET_CHARSET_NAME|MYSQLI_SERVER_PUBLIC_KEY
 * @phpstan-type MysqliDriverOptions = array<MysqliDriverOptionKey|non-empty-string, bool|float|int|string|null>
 * @psalm-type MysqliDriverOptions = array<MysqliDriverOptionKey|non-empty-string, bool|float|int|string|null>
 * @type MysqliDriverOptions = array<MysqliDriverOptionKey|non-empty-string, bool|float|int|string|null>
 * @phpstan-type MysqliResolvedDriverOptions = array<MysqliDriverOptionKey, int|string>
 * @psalm-type MysqliResolvedDriverOptions = array<MysqliDriverOptionKey, int|string>
 * @type MysqliResolvedDriverOptions = array<MysqliDriverOptionKey, int|string>
 * @phpstan-type MysqliConnectionParameters = array{hostname?: string, host?: string, username?: string, user?: string, password?: string, passwd?: string, pw?: string, database?: string, dbname?: string, db?: string, schema?: string, port?: int|string, socket?: string, use_ssl?: bool|int, client_key?: string, client_cert?: string, ca_cert?: string, ca_path?: string, cipher?: string, charset?: string, driver_options?: MysqliDriverOptions}
 * @psalm-type MysqliConnectionParameters = array{hostname?: string, host?: string, username?: string, user?: string, password?: string, passwd?: string, pw?: string, database?: string, dbname?: string, db?: string, schema?: string, port?: int|string, socket?: string, use_ssl?: bool|int, client_key?: string, client_cert?: string, ca_cert?: string, ca_path?: string, cipher?: string, charset?: string, driver_options?: MysqliDriverOptions}
 * @type MysqliConnectionParameters = array{hostname?: string, host?: string, username?: string, user?: string, password?: string, passwd?: string, pw?: string, database?: string, dbname?: string, db?: string, schema?: string, port?: int|string, socket?: string, use_ssl?: bool|int, client_key?: string, client_cert?: string, ca_cert?: string, ca_path?: string, cipher?: string, charset?: string, driver_options?: MysqliDriverOptions}
 */
class Connection extends AbstractConnection implements DriverAwareInterface
{
    protected ?DriverInterface $driver = null;

    protected ?string $driverName = null;

    /**
     * Constructor
     *
     * @param MysqliConnectionParameters|mysqli|null $connectionInfo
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

        /** @var MysqliConnectionParameters $p */
        $p = $this->connectionParameters;

        // validated up front so an invalid charset fails before a socket is opened
        $charset = $this->resolveCharset($p);

        /**
         * Given a list of key names, test for existence in $p.
         *
         * @param string[] $names
         * @phpstan-param string[] $names
         * @psalm-param string[] $names
         */
        $findParameterValue = static function (array $names) use ($p): ?string {
            foreach ($names as $name) {
                $value = $p[$name] ?? null;
                if (is_string($value)) {
                    return $value;
                }
            }

            return null;
        };

        $hostname = $findParameterValue(['hostname', 'host']);
        $username = $findParameterValue(['username', 'user']);
        $password = $findParameterValue(['password', 'passwd', 'pw']);
        $database = $findParameterValue(['database', 'dbname', 'db', 'schema']);
        $port     = null === ($p['port'] ?? null) ? null : (int) $p['port'];
        $socket   = $p['socket'] ?? null;

        // phpcs:ignore WebimpressCodingStandard.NamingConventions.ValidVariableName.NotCamelCaps
        $useSSL     = $p['use_ssl'] ?? 0;
        $clientKey  = $p['client_key'] ?? '';
        $clientCert = $p['client_cert'] ?? '';
        $caCert     = $p['ca_cert'] ?? '';
        $caPath     = $p['ca_path'] ?? '';
        $cipher     = $p['cipher'] ?? '';

        $resource       = $this->createResource();
        $this->resource = $resource;

        // MYSQLI_INIT_COMMAND runs during the handshake, i.e. before set_charset() below, so a
        // `SET NAMES` / `SET CHARACTER SET` command in it leaves the server charset out of step
        // with the client library charset state that escaping relies on. The `charset` connection
        // parameter is the charset-aware path.
        // todo(@tyrsson): raise with Simon whether MYSQLI_INIT_COMMAND should be rejected when it
        //                  contains a `SET NAMES` / `SET CHARACTER SET` command.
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

        if (null !== $charset) {
            // set_charset() must not be replaced with a `SET NAMES` query: only the former updates
            // the client library's charset state, which is what escaping relies on.
            $resource->set_charset($charset);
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

        if (false === $r) {
            throw new Exception\RuntimeException($resource->error);
        }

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
     * Validate the `charset` connection parameter.
     *
     * @param MysqliConnectionParameters $p
     * @phpstan-param MysqliConnectionParameters $p
     * @psalm-param MysqliConnectionParameters $p
     * @return string|null
     * @phpstan-return string|null
     * @psalm-return string|null
     * @throws Exception\InvalidConnectionParametersException
     */
    private function resolveCharset(array $p): ?string
    {
        $charset = $p['charset'] ?? null;

        if (! is_string($charset) || '' === $charset) {
            return null;
        }

        if (preg_match('/\A[A-Za-z0-9_]{1,64}\z/', $charset) !== 1) {
            throw new Exception\InvalidConnectionParametersException(
                'The "charset" connection parameter contains invalid characters',
                $this->connectionParameters,
            );
        }

        return $charset;
    }

    /**
     * @param MysqliConnectionParameters $p
     * @phpstan-param MysqliConnectionParameters $p
     * @psalm-param MysqliConnectionParameters $p
     * @return MysqliResolvedDriverOptions
     * @phpstan-return MysqliResolvedDriverOptions
     * @psalm-return MysqliResolvedDriverOptions
     * @throws InvalidArgumentException
     */
    private function resolveDriverOptions(array $p): array
    {
        if (! array_key_exists('driver_options', $p)) {
            return [];
        }

        // @mago-expect analysis:docblock-type-contradiction - driver_options reaches us from user configuration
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

                // @mago-expect analysis:mixed-assignment - constant() returns mixed; guarded by is_int() below
                $constant = constant($optionName);
                if (! is_int($constant)) {
                    continue;
                }

                $option = $constant;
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
