<?php declare(strict_types=1);

namespace Warexo\Tests\Unit\Core\Checkout\Cart;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\CartBehavior;
use Shopware\Core\Checkout\Cart\LineItem\CartDataCollection;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Price\CashRounding;
use Shopware\Core\Checkout\Cart\Price\GrossPriceCalculator;
use Shopware\Core\Checkout\Cart\Price\NetPriceCalculator;
use Shopware\Core\Checkout\Cart\Price\QuantityPriceCalculator;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\PriceCollection;
use Shopware\Core\Checkout\Cart\Price\Struct\QuantityPriceDefinition;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRule;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Checkout\Cart\Tax\TaxCalculator;
use Shopware\Core\Content\Product\Cart\ProductGatewayInterface;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Pricing\CashRoundingConfig;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Warexo\Core\Checkout\Cart\ProductOptionCartCollector;
use Warexo\Core\Checkout\Cart\ProductOptionCartProcessor;
use Warexo\Core\Content\ProductOption\Aggregate\ProductOptionValue\WarexoProductOptionValueCollection;
use Warexo\Core\Content\ProductOption\Aggregate\ProductOptionValue\WarexoProductOptionValueEntity;
use Warexo\Core\Content\ProductOption\WarexoProductOptionCollection;
use Warexo\Core\Content\ProductOption\WarexoProductOptionEntity;

#[CoversClass(ProductOptionCartCollector::class)]
#[CoversClass(ProductOptionCartProcessor::class)]
final class ProductOptionCartProcessorTest extends TestCase
{
    public function testPriceRemainsStableWhenCoreProductDataIsNotReloaded(): void
    {
        $productId = 'c0dec0dec0dec0dec0dec0dec0de4001';
        $optionId = 'c0dec0dec0dec0dec0dec0dec0de4002';
        $valueId = 'c0dec0dec0dec0dec0dec0dec0de4003';

        $context = $this->createMock(SalesChannelContext::class);
        $context->method('getContext')->willReturn(Context::createDefaultContext());
        $context->method('getTaxState')->willReturn(CartPrice::TAX_STATE_GROSS);
        $context->method('getItemRounding')->willReturn(new CashRoundingConfig(2, 0.01, true));

        $calculator = $this->calculator();
        $taxRules = new TaxRuleCollection([new TaxRule(19)]);
        $definition = new QuantityPriceDefinition(20, $taxRules, 3);
        $lineItem = new LineItem('configured-product', LineItem::PRODUCT_LINE_ITEM_TYPE, $productId, 3);
        $lineItem->setPriceDefinition($definition);
        $lineItem->setPrice($calculator->calculate($definition, $context));
        $lineItem->setPayloadValue('warexoProductOptions', [$optionId => $valueId]);
        $cart = (new Cart('cart'))->add($lineItem);

        $value = new WarexoProductOptionValueEntity();
        $value->setId($valueId);
        $value->setProductOptionId($optionId);
        $value->setName('Finish');
        $value->setSurcharge(['type' => '%', 'price' => 10]);
        $option = new WarexoProductOptionEntity();
        $option->setId($optionId);
        $option->setName('Surface');
        $option->setProductOptionValues(new WarexoProductOptionValueCollection([$value]));
        $product = new ProductEntity();
        $product->setId($productId);
        $product->addExtension('warexoProductOptions', new WarexoProductOptionCollection([$option]));

        $repository = $this->createMock(EntityRepository::class);
        $repository->method('search')->willReturn(new EntitySearchResult(
            'product',
            1,
            new ProductCollection([$product]),
            null,
            new Criteria([$productId]),
            $context->getContext()
        ));

        $salesChannelProduct = new SalesChannelProductEntity();
        $salesChannelProduct->setId($productId);
        $salesChannelProduct->setCalculatedPrice($calculator->calculate(new QuantityPriceDefinition(25, $taxRules, 1), $context));
        $salesChannelProduct->setCalculatedPrices(new PriceCollection([
            $calculator->calculate(new QuantityPriceDefinition(25, $taxRules, 2), $context),
            $calculator->calculate(new QuantityPriceDefinition(20, $taxRules, 5), $context),
        ]));

        $gateway = $this->createMock(ProductGatewayInterface::class);
        $gateway->expects(static::exactly(2))
            ->method('get')
            ->with([$productId], $context)
            ->willReturn(new ProductCollection([$salesChannelProduct]));
        $collector = new ProductOptionCartCollector($repository, $gateway);
        $processor = new ProductOptionCartProcessor($calculator);

        for ($pass = 0; $pass < 3; ++$pass) {
            $data = new CartDataCollection();
            if ($pass === 0) {
                $data->set('product-' . $productId, $salesChannelProduct);
            }

            $collector->collect($data, $cart, $context, new CartBehavior());
            $processor->process($data, $cart, $cart, $context, new CartBehavior());

            $lineItem = $cart->getLineItems()->get('configured-product');
            static::assertNotNull($lineItem);
            static::assertSame(22.0, $lineItem->getPrice()?->getUnitPrice());
            static::assertSame(66.0, $lineItem->getPrice()?->getTotalPrice());
            $priceDefinition = $lineItem->getPriceDefinition();
            static::assertInstanceOf(QuantityPriceDefinition::class, $priceDefinition);
            static::assertSame(22.0, $priceDefinition->getPrice());

            // Model the persisted cart: the price definition survives, but collected data does not.
            $cart->setData(null);
            $cart = unserialize(serialize($cart));
            static::assertInstanceOf(Cart::class, $cart);
        }
    }

    public function testMissingTrustedProductPriceDoesNotModifyExistingPrice(): void
    {
        $calculator = $this->calculator();
        $context = $this->createMock(SalesChannelContext::class);
        $context->method('getTaxState')->willReturn(CartPrice::TAX_STATE_GROSS);
        $context->method('getItemRounding')->willReturn(new CashRoundingConfig(2, 0.01, true));

        $definition = new QuantityPriceDefinition(22, new TaxRuleCollection([new TaxRule(19)]), 1);
        $price = $calculator->calculate($definition, $context);
        $item = new LineItem('configured-product', LineItem::PRODUCT_LINE_ITEM_TYPE, 'product');
        $item->setPriceDefinition($definition);
        $item->setPrice($price);
        $cart = (new Cart('cart'))->add($item);
        $data = new CartDataCollection([
            'optionValueSelections' => [
                $item->getId() => [['surcharge' => ['type' => '%', 'price' => 10]]],
            ],
        ]);

        (new ProductOptionCartProcessor($calculator))->process($data, $cart, $cart, $context, new CartBehavior());

        static::assertSame($definition, $item->getPriceDefinition());
        static::assertSame($price, $item->getPrice());
    }

    private function calculator(): QuantityPriceCalculator
    {
        $taxCalculator = new TaxCalculator();

        return new QuantityPriceCalculator(
            new GrossPriceCalculator($taxCalculator, new CashRounding()),
            new NetPriceCalculator($taxCalculator, new CashRounding())
        );
    }
}
