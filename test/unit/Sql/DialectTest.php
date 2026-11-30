<?php

declare(strict_types=1);

namespace PhpDbTest\Mysql\Sql;

use Closure;
use PhpDb\Mysql\Sql\Ddl\ColumnOptionRenderer;
use PhpDb\Mysql\Sql\Dialect;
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

use function array_map;
use function strval;

#[Group('unit')]
#[CoversClass(Dialect::class)]
final class DialectTest extends TestCase
{
    /** @return array<string, array{Closure(): SqlInterface}> */
    public static function standardStatementProvider(): array
    {
        return [
            'select with neither limit nor offset' => [static fn(): SqlInterface => new Select('test')],
            'select with a limit only'             => [static fn(): SqlInterface => (new Select('test'))->limit(10)],
            'select with a limit and an offset'    => [
                static fn(): SqlInterface => (new Select('test'))->limit(10)
                    ->offset(5),
            ],
            'insert'                               => [static fn(): SqlInterface => new Insert('test')],
            'update'                               => [static fn(): SqlInterface => new Update('test')],
            'delete'                               => [static fn(): SqlInterface => new Delete('test')],
            'create table'                         => [static fn(): SqlInterface => new CreateTable('test')],
            'alter table'                          => [static fn(): SqlInterface => new AlterTable('test')],
            'drop table'                           => [static fn(): SqlInterface => new DropTable('test')],
        ];
    }

    #[Test]
    public function namesTheMaximumLimitForASelectWithOnlyAnOffset(): void
    {
        $clauses = (new Dialect())->clauseRenderers((new Select('test'))->offset(5));

        static::assertSame([Select::LIMIT => 'LIMIT 18446744073709551615'], array_map(strval(...), $clauses));
    }

    #[Test]
    public function rendersColumnDefinitionsWithOneColumnOptionRenderer(): void
    {
        $dialect  = new Dialect();
        $renderer = $dialect->columnRenderer();

        static::assertInstanceOf(ColumnOptionRenderer::class, $renderer);
        static::assertSame($renderer, $dialect->columnRenderer());
    }

    /** @param Closure(): SqlInterface $statement */
    #[Test]
    #[DataProvider('standardStatementProvider')]
    public function rendersNoClauseOfAnyOtherStatementItself(Closure $statement): void
    {
        static::assertSame([], (new Dialect())->clauseRenderers($statement()));
    }

    #[Test]
    public function reusesTheMaximumLimitClauseBetweenSelects(): void
    {
        $dialect = new Dialect();

        static::assertSame(
            $dialect->clauseRenderers((new Select('a'))->offset(1))[Select::LIMIT],
            $dialect->clauseRenderers((new Select('b'))->offset(2))[Select::LIMIT],
        );
    }
}
