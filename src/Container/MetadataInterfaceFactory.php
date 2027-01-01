<?php

declare(strict_types=1);

namespace PhpDb\Mysql\Container;

use PhpDb\Adapter\AdapterInterface;
use PhpDb\Adapter\SchemaAwareInterface;
use PhpDb\Metadata\MetadataInterface;
use PhpDb\Mysql\Metadata;
use Psr\Container\ContainerInterface;

final class MetadataInterfaceFactory
{
    public const string ADAPTER_SERVICE_NAME = 'adapter_service_name';

    /**
     * @param array<string, mixed>|null $options
     *
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \Psr\Container\NotFoundExceptionInterface
     *
     * @mago-expect analysis:unused-parameter
     */
    public function __invoke(
        ContainerInterface $container,
        string $requestedName,
        ?array $options = null,
    ): MetadataInterface&Metadata\Source {
        /**
         * @var class-string $adapterServiceName
         * @phpstan-var class-string $adapterServiceName
         * @psalm-var class-string $adapterServiceName
         */
        $adapterServiceName = $options[self::ADAPTER_SERVICE_NAME] ?? AdapterInterface::class;

        /**
         * @var AdapterInterface&SchemaAwareInterface $adapterService
         * @phpstan-var AdapterInterface&SchemaAwareInterface $adapterService
         * @psalm-var AdapterInterface&SchemaAwareInterface $adapterService
         */
        $adapterService = $container->get($adapterServiceName);

        return new Metadata\Source($adapterService);
    }
}
