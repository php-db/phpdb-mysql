<?php

declare(strict_types=1);

namespace PhpDb\Mysql\Container;

use PhpDb\Adapter\Driver\ConnectionInterface;
use PhpDb\Adapter\Exception\InvalidConnectionParametersException;
use PhpDb\Exception\ExceptionInterface as PhpDbExceptionInterface;
use PhpDb\Mysql\Connection;
use Psr\Container\ContainerInterface;

/**
 * @import-type MysqliConnectionParameters from Connection
 * @phpstan-import-type MysqliConnectionParameters from Connection
 * @psalm-import-type MysqliConnectionParameters from Connection
 */
final class ConnectionInterfaceFactory
{
    /**
     * @param array{connection?: MysqliConnectionParameters, ...<array-key, mixed>}|null $options
     *
     * @throws PhpDbExceptionInterface
     *
     * @mago-expect analysis:unused-parameter
     */
    public function __invoke(
        ContainerInterface $container,
        string $requestedName,
        ?array $options = null,
    ): ConnectionInterface&Connection {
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
