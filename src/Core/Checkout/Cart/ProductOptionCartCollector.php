<?php declare(strict_types=1);

namespace Warexo\Core\Checkout\Cart;

use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\CartBehavior;
use Shopware\Core\Checkout\Cart\CartDataCollectorInterface;
use Shopware\Core\Checkout\Cart\LineItem\CartDataCollection;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Content\Product\Cart\ProductGatewayInterface;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Warexo\Core\Content\ProductOption\Aggregate\ProductOptionValue\WarexoProductOptionValueEntity;
use Warexo\Core\Content\ProductOption\WarexoProductOptionCollection;
use Warexo\Core\Content\ProductOption\WarexoProductOptionEntity;

class ProductOptionCartCollector implements CartDataCollectorInterface
{
    public const PRODUCT_DATA_KEY = 'warexoProductOptionProducts';

    public function __construct(
        private readonly EntityRepository $productRepository,
        private readonly ProductGatewayInterface $productGateway
    ) {
    }

    public function collect(CartDataCollection $data, Cart $original, SalesChannelContext $context, CartBehavior $behavior): void
    {
        $selections = [];
        $missingProductIds = [];

        $lineItems = $original->getLineItems()->filterType(LineItem::PRODUCT_LINE_ITEM_TYPE);

        foreach ($lineItems as $lineItem) {
            $selectedOptions = $lineItem->getPayloadValue('warexoProductOptions');
            if (!is_array($selectedOptions)) {
                continue;
            }

            $product = $this->getLineItemProduct($lineItem, $context);
            $options = $product->getExtension('warexoProductOptions');
            if (!$options instanceof WarexoProductOptionCollection || count($options) === 0) {
                continue;
            }

            $lineSelection = [];
            /** @var WarexoProductOptionEntity $option */
            foreach ($options as $option) {
                if (!isset($selectedOptions[$option->getId()])) {
                    continue;
                }

                $value = $this->resolveSelectedOptionValue($option, $selectedOptions[$option->getId()]);
                if (!$value instanceof WarexoProductOptionValueEntity) {
                    continue;
                }

                $lineSelection[] = [
                    'option' => $option->getName(),
                    'value' => $value->getName(),
                    'surcharge' => $value->getSurcharge(),
                ];
            }

            if ($lineSelection !== []) {
                $selections[$lineItem->getId()] = $lineSelection;

                $referencedId = $lineItem->getReferencedId();
                if ($referencedId !== null
                    && !DecimalQuantityCartData::has($data, $lineItem)
                    && !$data->get('product-' . $referencedId) instanceof SalesChannelProductEntity
                ) {
                    $missingProductIds[$referencedId] = $referencedId;
                }
            }
        }
        $data->set('optionValueSelections', $selections);

        // Shopware can reuse persisted price definitions without loading product data.
        // Keep any additional products separate from the core collector's data.
        $products = [];
        if ($missingProductIds !== []) {
            foreach ($this->productGateway->get(array_values($missingProductIds), $context) as $product) {
                if ($product instanceof SalesChannelProductEntity) {
                    $products[$product->getId()] = $product;
                }
            }
        }
        $data->set(self::PRODUCT_DATA_KEY, $products);
    }

    private function getLineItemProduct(LineItem $lineItem, SalesChannelContext $context): ProductEntity
    {
        $criteria = new Criteria([$lineItem->getReferencedId()]);
        $criteria->addAssociation('warexoProductOptions');
        $criteria->addAssociation('warexoProductOptions.productOptionValues');
        $product = $this->productRepository->search($criteria, $context->getContext())->getEntities()->first();
        if ($product instanceof ProductEntity) {
            return $product;
        }

        throw new \RuntimeException('Line item has no product');
    }

    private function resolveSelectedOptionValue(WarexoProductOptionEntity $option, mixed $selectedValueId): ?WarexoProductOptionValueEntity
    {
        if (!is_string($selectedValueId)) {
            return null;
        }

        $optionValues = $option->getProductOptionValues();
        if ($optionValues === null) {
            return null;
        }

        foreach ($optionValues as $optionValue) {
            if (!$optionValue instanceof WarexoProductOptionValueEntity) {
                continue;
            }

            if ($optionValue->getId() !== $selectedValueId) {
                continue;
            }

            if ($optionValue->getProductOptionId() !== $option->getId()) {
                return null;
            }

            return $optionValue;
        }

        return null;
    }
}
