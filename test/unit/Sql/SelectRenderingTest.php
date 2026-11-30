<?php

declare(strict_types=1);

namespace PhpDbTest\Mysql\Sql;

use Override;
use PhpDb\Adapter\AdapterInterface;
use PhpDb\Adapter\Driver\DriverInterface;
use PhpDb\Adapter\Driver\Pdo\AbstractPdoConnection;
use PhpDb\Adapter\Driver\Pdo\Result;
use PhpDb\Adapter\Driver\Pdo\Statement;
use PhpDb\Adapter\ParameterContainer;
use PhpDb\Adapter\StatementContainerInterface;
use PhpDb\Mysql\AdapterPlatform;
use PhpDb\Mysql\Pdo\Driver;
use PhpDb\Mysql\Sql\Dialect;
use PhpDb\Mysql\Sql\LimitRenderer;
use PhpDb\Sql\Predicate\In;
use PhpDb\Sql\Select;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
#[CoversMethod(Dialect::class, 'clauseRenderers')]
#[CoversMethod(LimitRenderer::class, 'renderClause')]
final class SelectRenderingTest extends TestCase
{
    protected AdapterPlatform $platform;

    #[Test]
    public function limitAndOffset(): void
    {
        $select = (new Select('test'))->limit(10)
            ->offset(5);
        $sql = $select->getSqlString($this->platform);

        static::assertStringContainsString('LIMIT 10', $sql);
        static::assertStringContainsString('OFFSET 5', $sql);
    }

    #[Test]
    public function limitOnly(): void
    {
        $select = (new Select('test'))->limit(10);
        $sql    = $select->getSqlString($this->platform);

        static::assertStringContainsString('LIMIT 10', $sql);
        static::assertStringNotContainsString('OFFSET', $sql);
    }

    #[Test]
    public function noLimitOrOffset(): void
    {
        $sql = (new Select('test'))->getSqlString($this->platform);

        static::assertStringNotContainsString('LIMIT', $sql);
        static::assertStringNotContainsString('OFFSET', $sql);
    }

    #[Test]
    public function offsetWithoutLimit(): void
    {
        $select = (new Select('test'))->offset(5);
        $sql    = $select->getSqlString($this->platform);

        static::assertStringContainsString('LIMIT 18446744073709551615', $sql);
        static::assertStringContainsString('OFFSET 5', $sql);
    }

    #[Test]
    public function offsetWithoutLimitInASubselectBuiltWithoutThePlatform(): void
    {
        $subselect = (new Select('film_actor'))->columns(['film_id'])->offset(5);
        $select    = (new Select('film'))->columns(['title'])->where([new In('film_id', $subselect)]);

        static::assertSame(
            'SELECT `film`.`title` AS `title` FROM `film` WHERE `film_id` IN'
                . ' (SELECT `film_actor`.`film_id` AS `film_id` FROM `film_actor`'
                . ' LIMIT 18446744073709551615 OFFSET 5)',
            $select->getSqlString($this->platform),
        );
    }

    #[Test]
    public function prepareStatementBindsASubselectOffsetUnderItsOwnPrefix(): void
    {
        $subselect = (new Select('film_actor'))->columns(['film_id'])->offset(5);
        $select    = (new Select('film'))->columns(['title'])
            ->where([new In('film_id', $subselect)])
            ->offset(20);

        $parameterContainer = new ParameterContainer();
        $statementContainer = $this->createStub(StatementContainerInterface::class);
        $statementContainer->method('getParameterContainer')->willReturn($parameterContainer);

        $driver = $this->createStub(DriverInterface::class);
        $driver->method('formatParameterName')
            ->willReturnCallback(static fn(string $name): string => ":{$name}");

        $adapter = $this->createStub(AdapterInterface::class);
        $adapter->method('getPlatform')->willReturn($this->platform);
        $adapter->method('getDriver')->willReturn($driver);

        $select->prepareStatement($adapter, $statementContainer);

        static::assertSame(['subselect1offset' => 5, 'offset' => 20], $parameterContainer->getNamedArray());
    }

    #[Test]
    public function prepareStatementBindsLimitAndOffsetParameters(): void
    {
        $select = (new Select('test'))->limit(10)
            ->offset(5);

        $parameterContainer = new ParameterContainer();

        $sql                = '';
        $statementContainer = $this->createMock(StatementContainerInterface::class);
        $statementContainer->method('getParameterContainer')->willReturn($parameterContainer);
        $statementContainer->expects($this->once())
            ->method('setSql')
            ->willReturnCallback(
                static function (?string $sqlString) use (&$sql, $statementContainer): StatementContainerInterface {
                    $sql = (string) $sqlString;

                    return $statementContainer;
                },
            );

        $driver = $this->createStub(DriverInterface::class);
        $driver->method('formatParameterName')
            ->willReturnCallback(static fn(string $name): string => ":{$name}");

        $adapter = $this->createStub(AdapterInterface::class);
        $adapter->method('getPlatform')->willReturn($this->platform);
        $adapter->method('getDriver')->willReturn($driver);

        $result = $select->prepareStatement($adapter, $statementContainer);

        static::assertSame($statementContainer, $result);
        static::assertSame(10, $parameterContainer->offsetGet('limit'));
        static::assertSame(5, $parameterContainer->offsetGet('offset'));
        static::assertStringContainsString('LIMIT :limit', $sql);
        static::assertStringContainsString('OFFSET :offset', $sql);
    }

    #[Override]
    protected function setUp(): void
    {
        $driver = new Driver(
            $this->createStub(AbstractPdoConnection::class),
            $this->createStub(Statement::class),
            $this->createStub(Result::class),
        );
        $this->platform = new AdapterPlatform($driver);
    }
}
