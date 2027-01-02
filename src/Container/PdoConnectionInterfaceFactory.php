<?php

declare(strict_types=1);

namespace PhpDb\Mysql\Container;

use PDOException;
use PhpDb\Adapter\Driver\ConnectionInterface;
use PhpDb\Adapter\Driver\PdoConnectionInterface;
use PhpDb\Adapter\Exception\InvalidConnectionParametersException;
use PhpDb\Exception\ExceptionInterface as PhpDbExceptionInterface;
use PhpDb\Mysql\Pdo\Connection;
use Psr\Container\ContainerInterface;

/**
 * @import-type ConnectionParameters from ConnectionInterface
 * @phpstan-import-type ConnectionParameters from ConnectionInterface
 * @psalm-import-type ConnectionParameters from ConnectionInterface
 */
final class PdoConnectionInterfaceFactory
{
    /**
     * @param array{connection?: ConnectionParameters, ...<array-key, mixed>}|null $options
     *
     * @throws PhpDbExceptionInterface
     * @throws PDOException When the driver name cannot be read from the resource.
     *
     * @mago-expect analysis:unused-parameter
     */
    public function __invoke(
        ContainerInterface $container,
        string $requestedName,
        ?array $options = null,
    ): PdoConnectionInterface&Connection {
        $conn = $options['connection'] ?? [];

        if ([] === $conn) {
            throw new InvalidConnectionParametersException(
                'Connection configuration must be an array of parameters passed via $options["connection"]',
                $conn,
            );
        }

        return new Connection($conn);
    }
}
