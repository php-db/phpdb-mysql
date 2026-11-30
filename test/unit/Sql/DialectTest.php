<?php

declare(strict_types=1);

namespace PhpDbTest\Mysql\Sql;

use PhpDb\Mysql\Sql\Ddl\ColumnOptionRenderer;
use PhpDb\Mysql\Sql\Dialect;
use PhpDb\Mysql\Sql\LimitRenderer;
use PhpDb\Sql\Ddl\AlterTable;
use PhpDb\Sql\Ddl\CreateTable;
use PhpDb\Sql\Ddl\DropTable;
use PhpDb\Sql\Delete;
use PhpDb\Sql\Insert;
use PhpDb\Sql\Select;
use PhpDb\Sql\SqlInterface;
use PhpDb\Sql\Update;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_keys;

#[Group('unit')]
#[CoversClass(Dialect::class)]
final class DialectTest extends TestCase
{
    /** @return array<string, array{SqlInterface}> */
    public static function standardStatementProvider(): array
    {
        return [
            'insert'       => [new Insert('test')],
            'update'       => [new Update('test')],
            'delete'       => [new Delete('test')],
            'create table' => [new CreateTable('test')],
            'alter table'  => [new AlterTable('test')],
            'drop table'   => [new DropTable('test')],
        ];
    }

    #[Test]
    public function rendersColumnDefinitionsWithMysqlColumnOptions(): void
    {
        static::assertInstanceOf(ColumnOptionRenderer::class, (new Dialect())->columnRenderer());
    }

    #[Test]
    #[DataProvider('standardStatementProvider')]
    public function rendersNoClauseOfAnyOtherStatementItself(SqlInterface $statement): void
    {
        static::assertSame([], (new Dialect())->clauseRenderers($statement));
    }

    #[Test]
    public function rendersOnlyTheLimitOfASelectItself(): void
    {
        $renderers = (new Dialect())->clauseRenderers(new Select('test'));

        static::assertSame([Select::LIMIT], array_keys($renderers));
        static::assertInstanceOf(LimitRenderer::class, $renderers[Select::LIMIT]);
    }
}
