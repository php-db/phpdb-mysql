<?php

declare(strict_types=1);

namespace PhpDb\Mysql;

use mysqli;
use Override;
use PDO;
use PhpDb\Adapter\Driver\DriverInterface;
use PhpDb\Adapter\Exception;
use PhpDb\Adapter\Platform\AbstractPlatform;
use PhpDb\Sql\Dialect\DialectInterface;

use function implode;
use function str_replace;

final class AdapterPlatform extends AbstractPlatform
{
    final public const PLATFORM_NAME = 'MySQL';

    /**
     * {@inheritDoc}
     */
    protected array $quoteIdentifier = ['`', '`'];

    /**
     * {@inheritDoc}
     */
    protected string $quoteIdentifierTo = '``';

    /**
     * NOTE: Include dashes for MySQL only, need tests for others platforms
     */
    protected string $quoteIdentifierFragmentPattern = '/([^0-9,a-z,A-Z$_\-:])/i';

    private ?Sql\Dialect $dialect = null;

    public function __construct(
        protected readonly DriverInterface|mysqli|PDO $driver,
    ) {}

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function getDialect(): DialectInterface
    {
        return $this->dialect ??= new Sql\Dialect();
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function getName(): string
    {
        return self::PLATFORM_NAME;
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function quoteIdentifierChain(array|string $identifierChain): string
    {
        return '`' . implode('`.`', (array) str_replace('`', replace: '``', subject: $identifierChain)) . '`';
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function quoteTrustedValue(int|float|string|bool $value): ?string
    {
        $quotedViaDriverValue = $this->quoteViaDriver($value);

        return $quotedViaDriverValue ?? parent::quoteTrustedValue($value);
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function quoteValue(string $value): string
    {
        return (
            $this->quoteViaDriver($value)
                ?? throw Exception\RuntimeException::forVulnerablePlatformQuote(static::class, __METHOD__)
        );
    }

    protected function quoteViaDriver(string $value): ?string
    {
        // todo(@tyrsson): verify this can not return a PDOStatement instance
        $resource = $this->driver instanceof DriverInterface
            ? $this->driver->getConnection()->getResource()
            : $this->driver;

        if ($resource instanceof mysqli) {
            // @mago-expect lint:string-style
            return '\'' . $resource->real_escape_string($value) . '\'';
        }

        if ($resource instanceof PDO) {
            return $resource->quote($value);
        }

        return null;
    }
}
