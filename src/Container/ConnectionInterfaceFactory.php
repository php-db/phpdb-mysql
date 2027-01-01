<?php

declare(strict_types=1);

namespace PhpDb\Mysql\Container;

use PhpDb\Adapter\Driver\ConnectionInterface;
use PhpDb\Adapter\Exception\InvalidConnectionParametersException;
use PhpDb\Exception\ExceptionInterface as PhpDbExceptionInterface;
use PhpDb\Mysql\Connection;
use Psr\Container\ContainerInterface;

use function is_array;

final class ConnectionInterfaceFactory
{
    /**
     * @param array<string, mixed>|null $options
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
        if (! is_array($conn) || [] === $conn) {
            throw new InvalidConnectionParametersException(
                'Connection configuration must be an array of parameters passed via $options["connection"]',
                is_array($conn) ? $conn : [],
            );
        }

        return new Connection($conn);
    }
}
