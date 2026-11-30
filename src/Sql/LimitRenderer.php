<?php

declare(strict_types=1);

namespace PhpDb\Mysql\Sql;

use Override;
use PhpDb\Sql\Dialect\ClauseRendererInterface;
use PhpDb\Sql\Dialect\RenderContext;
use PhpDb\Sql\Select;
use PhpDb\Sql\SqlInterface;

/**
 * MySQL has no OFFSET clause of its own, so an offset without a limit names the maximum unsigned
 * bigint as the limit.
 */
final class LimitRenderer implements ClauseRendererInterface
{
    #[Override]
    public function renderClause(SqlInterface $statement, RenderContext $context): ?string
    {
        if (! $statement instanceof Select || null !== $statement->getLimit() || null === $statement->getOffset()) {
            return null;
        }

        return 'LIMIT 18446744073709551615';
    }
}
