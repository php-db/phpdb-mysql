<?php

declare(strict_types=1);

namespace PhpDb\Mysql\Sql;

use Override;
use PhpDb\Sql\Dialect\ClauseRendererInterface;
use PhpDb\Sql\Dialect\ColumnRendererInterface;
use PhpDb\Sql\Dialect\DialectInterface;
use PhpDb\Sql\Select;
use PhpDb\Sql\SqlInterface;

/**
 * What MySQL renders differently from standard SQL: the limit of a select that has only an
 * offset, and the options of a column definition.
 */
final class Dialect implements DialectInterface
{
    /** @var array<string, ClauseRendererInterface> */
    private readonly array $selectRenderers;

    private readonly ColumnRendererInterface $columnRenderer;

    public function __construct()
    {
        $this->selectRenderers = [Select::LIMIT => new LimitRenderer()];
        $this->columnRenderer  = new Ddl\ColumnOptionRenderer();
    }

    #[Override]
    public function clauseRenderers(SqlInterface $statement): array
    {
        return $statement instanceof Select ? $this->selectRenderers : [];
    }

    #[Override]
    public function columnRenderer(): ColumnRendererInterface
    {
        return $this->columnRenderer;
    }
}
