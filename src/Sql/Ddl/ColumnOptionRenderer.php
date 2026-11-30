<?php

declare(strict_types=1);

namespace PhpDb\Mysql\Sql\Ddl;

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

    #[Override]
    public function renderColumn(
        ColumnInterface $column,
        string $standard,
        string $clause,
        RenderContext $context,
    ): string {
        return $this->processColumnOptions(
            $standard,
            $column->getOptions(),
            $context->platform,
            AlterTable::ADD_COLUMNS === $clause ? $this->resolveAfterOption(...) : null,
        );
    }

    private function resolveAfterOption(string $option, mixed $value, PlatformInterface $platform): ?string
    {
        if ('after' !== $option) {
            return null;
        }

        return $platform->quoteIdentifier((string) $value);
    }
}
