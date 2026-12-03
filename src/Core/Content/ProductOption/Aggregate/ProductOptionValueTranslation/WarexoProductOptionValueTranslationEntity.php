<?php declare(strict_types=1);

namespace Warexo\Core\Content\ProductOption\Aggregate\ProductOptionValueTranslation;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCustomFieldsTrait;
use Shopware\Core\Framework\DataAbstractionLayer\TranslationEntity;
use Warexo\Core\Content\ProductOption\Aggregate\ProductOptionValue\WarexoProductOptionValueEntity;

class WarexoProductOptionValueTranslationEntity extends TranslationEntity
{
    use EntityCustomFieldsTrait;

    protected string $productOptionValueId;

    protected ?WarexoProductOptionValueEntity $productOptionValue = null;

    protected ?string $name;

    protected ?string $description;

    public function getProductOptionValueId(): string
    {
        return $this->productOptionValueId;
    }

    public function setProductOptionValueId(string $productOptionValueId): void
    {
        $this->productOptionValueId = $productOptionValueId;
    }

    public function getProductOptionValue(): ?WarexoProductOptionValueEntity
    {
        return $this->productOptionValue;
    }

    public function setProductOptionValue(?WarexoProductOptionValueEntity $productOptionValue): void
    {
        $this->productOptionValue = $productOptionValue;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): void
    {
        $this->name = $name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }
}
