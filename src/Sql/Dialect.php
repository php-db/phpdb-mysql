<?php

declare(strict_types=1);

namespace PhpDb\Mysql\Sql;

use Override;
use PhpDb\Sql\Dialect\ColumnRendererInterface;
use PhpDb\Sql\Dialect\DialectInterface;
use PhpDb\Sql\Dialect\FixedClause;
use PhpDb\Sql\Select;
use PhpDb\Sql\SqlInterface;

/**
 * What MySQL renders differently from standard SQL: the limit of a select that has only an
 * offset, and the options of a column definition.
 */
final class Dialect implements DialectInterface
{
    /**
     * MySQL has no OFFSET clause of its own, so an offset without a limit names the maximum
     * unsigned bigint as the limit.
     *
     * @var array<string, FixedClause>
     */
    private readonly array $offsetWithoutLimit;

    private readonly ColumnRendererInterface $columnRenderer;

    public function __construct()
    {
        $this->offsetWithoutLimit = [Select::LIMIT => new FixedClause('LIMIT 18446744073709551615')];
        $this->columnRenderer     = new Ddl\ColumnOptionRenderer();
    }

    #[Override]
    public function clauseRenderers(SqlInterface $statement): array
    {
        if ($statement instanceof Select && null === $statement->getLimit() && null !== $statement->getOffset()) {
            return $this->offsetWithoutLimit;
        }

        return [];
    }

    #[Override]
    public function columnRenderer(): ColumnRendererInterface
    {
        return $this->columnRenderer;
    }
}
