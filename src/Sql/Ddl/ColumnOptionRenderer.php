<?php

declare(strict_types=1);

namespace PhpDb\Mysql\Sql\Ddl;

use Closure;
use Override;
use PhpDb\Adapter\Platform\PlatformInterface;
use PhpDb\Sql\Ddl\AlterTable;
use PhpDb\Sql\Ddl\Column\ColumnInterface;
use PhpDb\Sql\Dialect\ColumnRendererInterface;
use PhpDb\Sql\Dialect\RenderContext;

/**
 * MySQL renders each column with the storage and format options it accepts after the type, and
 * places an added column with AFTER.
 */
final class ColumnOptionRenderer implements ColumnRendererInterface
{
    use ColumnOptionTrait;

    /** @var Closure(string, mixed, PlatformInterface): ?string */
    private readonly Closure $afterResolver;

    public function __construct()
    {
        $this->afterResolver = self::resolveAfterOption(...);
    }

    private static function resolveAfterOption(string $option, mixed $value, PlatformInterface $platform): ?string
    {
        if ('after' !== $option) {
            return null;
        }

        return $platform->quoteIdentifier((string) $value);
    }

    #[Override]
    public function renderColumn(
        ColumnInterface $column,
        string $standard,
        string $clause,
        RenderContext $context,
    ): string {
        $options = $column->getOptions();

        if ([] === $options) {
            return $standard;
        }

        return $this->processColumnOptions(
            $standard,
            $options,
            $context->platform,
            AlterTable::ADD_COLUMNS === $clause ? $this->afterResolver : null,
        );
    }
}
