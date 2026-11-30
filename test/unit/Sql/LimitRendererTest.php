<?php

declare(strict_types=1);

namespace PhpDbTest\Mysql\Sql;

use Closure;
use PhpDb\Adapter\Platform\PlatformInterface;
use PhpDb\Mysql\Sql\LimitRenderer;
use PhpDb\Sql\Delete;
use PhpDb\Sql\Dialect\RenderContext;
use PhpDb\Sql\Select;
use PhpDb\Sql\SqlInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
#[CoversClass(LimitRenderer::class)]
final class LimitRendererTest extends TestCase
{
    /** @return array<string, array{Closure(): SqlInterface}> */
    public static function standardLimitProvider(): array
    {
        return [
            'neither limit nor offset' => [static fn(): SqlInterface => new Select('test')],
            'limit only'               => [static fn(): SqlInterface => (new Select('test'))->limit(10)],
            'limit and offset'         => [
                static fn(): SqlInterface => (new Select('test'))->limit(10)
                    ->offset(5),
            ],
            'not a select'             => [static fn(): SqlInterface => new Delete('test')],
        ];
    }

    #[Test]
    public function anOffsetWithoutALimitNamesTheMaximumLimit(): void
    {
        static::assertSame(
            'LIMIT 18446744073709551615',
            (new LimitRenderer())->renderClause((new Select('test'))->offset(5), $this->context()),
        );
    }

    /** @param Closure(): SqlInterface $statement */
    #[Test]
    #[DataProvider('standardLimitProvider')]
    public function theLimitIsLeftToStandardSqlOtherwise(Closure $statement): void
    {
        static::assertNull((new LimitRenderer())->renderClause($statement(), $this->context()));
    }

    private function context(): RenderContext
    {
        return new RenderContext(
            $this->createStub(PlatformInterface::class),
            null,
            null,
            '',
            static fn(): string => '',
            static fn(): string => '',
        );
    }
}
