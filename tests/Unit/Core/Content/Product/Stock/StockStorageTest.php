<?php declare(strict_types=1);

namespace Warexo\Tests\Unit\Core\Content\Product\Stock;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Product\Events\InvalidateProductCache;
use Shopware\Core\Content\Product\Stock\AbstractStockStorage;
use Shopware\Core\Content\Product\Stock\StockAlteration;
use Shopware\Core\Content\Product\Stock\StockData;
use Shopware\Core\Content\Product\Stock\StockDataCollection;
use Shopware\Core\Content\Product\Stock\StockLoadRequest;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Warexo\Core\Content\Product\Quantity\DecimalQuantityFeatureDecider;
use Warexo\Core\Content\Product\Stock\StockStorage;

final class StockStorageTest extends TestCase
{
    #[DataProvider('decimalModes')]
    public function testStockChangeInvalidatesImmediatelyAfterBothStocksAreUpdated(bool $decimal): void
    {
        $productId = Uuid::randomHex();
        $changes = [
            new StockAlteration(Uuid::randomHex(), $productId, 0, 1000),
            new StockAlteration(Uuid::randomHex(), $productId, 0, 500),
        ];
        $context = Context::createDefaultContext();
        $order = [];
        $inner = $this->createMock(AbstractStockStorage::class);
        $inner->expects(static::once())->method('alter')->with($changes, $context)
            ->willReturnCallback(static function () use (&$order): void {
                $order[] = 'core';
            });
        $connection = $this->createMock(Connection::class);
        $connection->method('transactional')->willReturnCallback(static fn (callable $callback) => $callback());
        $connection->expects($decimal ? static::once() : static::never())->method('executeStatement')
            ->willReturnCallback(static function () use (&$order): int {
                $order[] = 'decimal';

                return 1;
            });
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(InvalidateProductCache::class, static function (InvalidateProductCache $event) use (&$order, $productId): void {
            static::assertSame([$productId], $event->getIds());
            static::assertTrue($event->force);
            $order[] = 'cache';
        });

        (new StockStorage($inner, $connection, $this->featureDecider($decimal), $dispatcher))->alter($changes, $context);

        static::assertSame($decimal ? ['core', 'decimal', 'cache'] : ['core', 'cache'], $order);
    }

    public function testDecimalStockIsAttachedAsAnExtensionOfCoreStockData(): void
    {
        $productId = Uuid::randomHex();
        $context = $this->createMock(SalesChannelContext::class);
        $stock = new StockData($productId, 2500, true);
        $collection = new StockDataCollection([$stock]);
        $request = new StockLoadRequest([$productId]);
        $inner = $this->createMock(AbstractStockStorage::class);
        $inner->expects(static::once())->method('load')->with($request, $context)->willReturn($collection);
        $connection = $this->createMock(Connection::class);
        $connection->expects(static::once())->method('fetchAllAssociativeIndexed')->willReturn([
            $productId => ['stock' => '2.500', 'min_purchase' => '0.500', 'max_purchase' => null, 'purchase_steps' => '0.500'],
        ]);

        $result = (new StockStorage($inner, $connection, $this->featureDecider(true), new EventDispatcher()))->load($request, $context);

        static::assertSame($collection, $result);
        static::assertSame(2500, $stock->stock);
        $extension = $stock->getExtension('warexoExtension');
        static::assertInstanceOf(ArrayStruct::class, $extension);
        static::assertSame('2.500', $extension->get('decimalStock'));
        static::assertSame('0.500', $extension->get('decimalPurchaseSteps'));
    }

    public function testFailedStockChangeDoesNotInvalidateOrMirrorStock(): void
    {
        $inner = $this->createMock(AbstractStockStorage::class);
        $inner->method('alter')->willThrowException(new \RuntimeException('Stock write failed'));
        $connection = $this->createMock(Connection::class);
        $connection->method('transactional')->willReturnCallback(static fn (callable $callback) => $callback());
        $connection->expects(static::never())->method('executeStatement');
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(InvalidateProductCache::class, static function (): void {
            static::fail('Failed stock changes must not invalidate product pages.');
        });
        $storage = new StockStorage($inner, $connection, $this->featureDecider(true), $dispatcher);

        $this->expectExceptionMessage('Stock write failed');
        $storage->alter([new StockAlteration(Uuid::randomHex(), Uuid::randomHex(), 0, 1)], Context::createDefaultContext());
    }

    public function testDraftStockChangeDoesNotWriteDecimalStockOrInvalidateLivePages(): void
    {
        $inner = $this->createMock(AbstractStockStorage::class);
        $inner->expects(static::once())->method('alter');
        $connection = $this->createMock(Connection::class);
        $connection->expects(static::never())->method('transactional');
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(InvalidateProductCache::class, static function (): void {
            static::fail('Draft writes must not invalidate live product pages.');
        });

        (new StockStorage($inner, $connection, $this->featureDecider(true), $dispatcher))->alter(
            [new StockAlteration(Uuid::randomHex(), Uuid::randomHex(), 0, 1)],
            Context::createDefaultContext()->createWithVersionId(Uuid::randomHex())
        );
    }

    public static function decimalModes(): iterable
    {
        yield 'whole quantities' => [false];
        yield 'decimal quantities' => [true];
    }

    private function featureDecider(bool $enabled): DecimalQuantityFeatureDecider
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('get')->willReturn($enabled);

        return new DecimalQuantityFeatureDecider($config);
    }
}
