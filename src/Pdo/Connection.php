<?php

declare(strict_types=1);

namespace PhpDb\Mysql\Pdo;

use Override;
use PDO;
use PDOException;
use PDOStatement;
use PhpDb\Adapter\Driver\ConnectionInterface;
use PhpDb\Adapter\Driver\Pdo\AbstractPdoConnection;
use PhpDb\Adapter\Exception;
use PhpDb\Exception\ExceptionInterface as PhpDbExceptionInterface;

use function array_diff_key;
use function implode;
use function is_array;
use function is_bool;
use function is_int;
use function is_string;
use function preg_match;
use function sprintf;
use function str_contains;
use function strtolower;

/**
 * @phpstan-import-type PdoDriverOptions from AbstractPdoConnection
 * @psalm-import-type PdoDriverOptions from AbstractPdoConnection
 * @import-type PdoDriverOptions from AbstractPdoConnection
 *
 * @import-type ConnectionParameters from ConnectionInterface
 * @phpstan-import-type ConnectionParameters from ConnectionInterface
 * @psalm-import-type ConnectionParameters from ConnectionInterface
 */
final class Connection extends AbstractPdoConnection
{
    // @mago-expect analysis:write-only-property - read by the parent's final AbstractPdoConnection::getDsn()
    protected ?string $dsn = null;

    // @mago-expect analysis:write-only-property - read by AbstractConnection::getDriverName()
    protected ?string $driverName = null;

    /**
     * Constructor
     *
     * @param ConnectionParameters|PDO $connectionParameters
     * @phpstan-param ConnectionParameters|PDO $connectionParameters
     * @psalm-param ConnectionParameters|PDO $connectionParameters
     *
     * @throws Exception\InvalidArgumentException
     * @throws PDOException When the driver name cannot be read from the resource.
     */
    public function __construct(
        PDO|array $connectionParameters,
    ) {
        if (is_array($connectionParameters)) {
            $this->setConnectionParameters($connectionParameters);

            return;
        }

        $this->setResource($connectionParameters);
    }

    /**
     * {@inheritDoc}
     *
     * @throws Exception\InvalidConnectionParametersException
     * @throws Exception\RuntimeException
     */
    // @mago-expect lint:halstead
    #[Override]
    public function connect(): ConnectionInterface
    {
        if ($this->resource) {
            return $this;
        }

        $dsn        = null;
        $username   = null;
        $password   = null;
        $hostname   = null;
        $port       = null;
        $charset    = null;
        $database   = null;
        $unixSocket = null;
        $version    = null;
        $options    = [];

        foreach ($this->connectionParameters as $key => $value) {
            if (! is_string($key)) {
                continue;
            }

            $result = match (strtolower($key)) {
                'dsn'                                => $dsn = (string) $value,
                'user', 'username'                   => $username = (string) $value,
                'password', 'passwd', 'pw'           => $password = (string) $value,
                'host', 'hostname'                   => $hostname = (string) $value,
                'port'                               => $port = (int) $value,
                'charset'                            => $charset = (string) $value,
                'dbname', 'database', 'db', 'schema' => $database = (string) $value,
                'unix_socket'                        => $unixSocket = (string) $value,
                'version'                            => $version = (string) $value,
                // todo(@tyrsson): should we suppport sslmode for pdo pgsql?
                'driver_options' => $options = $this->mergeDriverOptions($options, $value),
                // Unknown connection parameters are ignored; PDO options must use driver_options.
                default => null,
            };
        }
        unset($result);

        if (null !== $hostname && null !== $unixSocket) {
            throw new Exception\InvalidConnectionParametersException(
                'Ambiguous connection parameters, both hostname and unix_socket parameters were set',
                $this->connectionParameters,
            );
        }

        if (null === $dsn) {
            $dsn = [];
            if (null !== $database) {
                $dsn[] = "dbname={$this->getDsnParameter('dbname', $database)}";
            }
            if (null !== $hostname) {
                $dsn[] = "host={$this->getDsnParameter('host', $hostname)}";
            }
            if (null !== $port) {
                $dsn[] = "port={$port}";
            }
            if (null !== $charset) {
                $dsn[] = "charset={$this->getDsnParameter('charset', $charset)}";
            }
            if (null !== $unixSocket) {
                $dsn[] = "unix_socket={$this->getDsnParameter('unix_socket', $unixSocket)}";
            }
            if (null !== $version) {
                $dsn[] = "version={$this->getDsnParameter('version', $version)}";
            }
            $dsn = 'mysql:' . implode(';', $dsn);
        }

        $this->dsn = $this->validateDsn($dsn);

        try {
            $this->resource = new PDO($dsn, $username, $password, $options);
            $this->resource->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->driverName = strtolower((string) $this->resource->getAttribute(PDO::ATTR_DRIVER_NAME));
        } catch (PDOException $e) {
            $code = $e->getCode();
            $code = is_int($code) ? $code : 0;
            throw new Exception\RuntimeException("Connect Error: {$e->getMessage()}", $code, $e);
        }

        return $this;
    }

    /**
     * {@inheritDoc}
     *
     * @throws PhpDbExceptionInterface
     * @throws PDOException
     */
    #[Override]
    public function getCurrentSchema(): string|false
    {
        if (! $this->isConnected()) {
            $this->connect();
        }

        /** @var PDO $resource */
        $resource = $this->resource;

        $result = $resource->query('SELECT DATABASE()');
        if (! $result instanceof PDOStatement) {
            return false;
        }

        /** @var string|false|null $value */
        $value = $result->fetchColumn();
        return is_string($value) ? $value : false;
    }

    #[Override]
    public function getLastGeneratedValue(?string $name = null): string|int|false|null
    {
        if (null === $this->resource) {
            return false;
        }

        try {
            return $this->resource->lastInsertId($name);
        } catch (PDOException) {
            // not all pdo drivers support lastInsertId; fall through to false
            // @mago-expect lint:no-empty-catch-clause
        }

        return false;
    }

    /**
     * {@inheritDoc}
     *
     * @throws Exception\InvalidConnectionParametersException
     */
    #[Override]
    public function validateDsn(string $dsn): string
    {
        if (! str_contains(strtolower($dsn), 'mysql:')) {
            throw new Exception\InvalidConnectionParametersException(
                'The "dsn" connection parameter must use the "mysql:" scheme',
                $this->connectionParameters,
            );
        }

        return $dsn;
    }

    /**
     * Return a value that is safe to interpolate into a generated DSN.
     *
     * @todo Promote to AbstractPdoConnection in php-db/phpdb as a protected method once a second
     *       PDO driver package needs it; the validation is generic to all semicolon-delimited
     *       PDO DSN formats and has no MySQL-specific dependencies.
     *
     * @throws Exception\InvalidConnectionParametersException If the value contains DSN control characters.
     */
    private function getDsnParameter(string $name, string $value): string
    {
        if (preg_match('/[;\x00-\x1f]/', $value) === 1) {
            throw new Exception\InvalidConnectionParametersException(
                sprintf('The "%s" connection parameter contains invalid characters', $name),
                $this->connectionParameters,
            );
        }

        return $value;
    }

    /**
     * @param PdoDriverOptions $options
     * @phpstan-param PdoDriverOptions $options
     * @psalm-param PdoDriverOptions $options
     * @return PdoDriverOptions
     * @phpstan-return PdoDriverOptions
     * @psalm-return PdoDriverOptions
     * @throws Exception\InvalidConnectionParametersException
     */
    private function mergeDriverOptions(array $options, mixed $driverOptions): array
    {
        if (! is_array($driverOptions)) {
            throw new Exception\InvalidConnectionParametersException(
                'The driver_options connection parameter must be an array',
                $this->connectionParameters,
            );
        }

        $validated = [];
        foreach ($driverOptions as $key => $value) {
            if (! is_int($key)) {
                throw new Exception\InvalidConnectionParametersException(
                    'The driver_options connection parameter must be keyed by integer PDO attribute constants',
                    $this->connectionParameters,
                );
            }

            if (is_string($value) && '' === $value) {
                throw new Exception\InvalidConnectionParametersException(
                    'The driver_options connection parameter values must be bool, int, or non-empty-string',
                    $this->connectionParameters,
                );
            }

            if (! is_string($value) && ! is_bool($value) && ! is_int($value)) {
                throw new Exception\InvalidConnectionParametersException(
                    'The driver_options connection parameter values must be bool, int, or non-empty-string',
                    $this->connectionParameters,
                );
            }

            $validated[$key] = $value;
        }

        return array_diff_key($options, $validated) + $validated;
    }
}
