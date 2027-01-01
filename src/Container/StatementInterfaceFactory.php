<?php

declare(strict_types=1);

namespace PhpDb\Mysql\Container;

use PhpDb\Adapter\Driver\StatementInterface;
use PhpDb\Mysql\Statement;
use Psr\Container\ContainerInterface;

final class StatementInterfaceFactory
{
    /**
     * @param array{
     *     buffer_results?: bool,
     *     ...<string, mixed>
     * }|null $options
     * @phpstan-param array{
     *     buffer_results?: bool,
     *     ...<string, mixed>
     * }|null $options
     * @psalm-param array{
     *     buffer_results?: bool,
     *     ...<string, mixed>
     * }|null $options
     *
     * @mago-expect analysis:unused-parameter
     */
    public function __invoke(
        ContainerInterface $container,
        string $requestedName,
        ?array $options = null,
    ): StatementInterface&Statement {
        return new Statement(
            bufferResults: $options['buffer_results'] ?? false,
        );
    }
}
