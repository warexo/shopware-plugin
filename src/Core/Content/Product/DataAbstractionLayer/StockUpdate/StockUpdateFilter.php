<?php

namespace Warexo\Core\Content\Product\DataAbstractionLayer\StockUpdate;

use Shopware\Core\Content\Product\DataAbstractionLayer\StockUpdate\AbstractStockUpdateFilter;
use Shopware\Core\Framework\Context;

class StockUpdateFilter extends AbstractStockUpdateFilter
{
    public function filter(array $ids, Context $context): array
    {
        return [];
    }
}
