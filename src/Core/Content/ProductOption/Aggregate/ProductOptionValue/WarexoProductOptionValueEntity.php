<?php declare(strict_types=1);

namespace Warexo\Core\Content\ProductOption\Aggregate\ProductOptionValue;

use Shopware\Core\Content\Media\MediaEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;
use Warexo\Core\Content\ProductOption\WarexoProductOptionEntity;

class WarexoProductOptionValueEntity extends Entity
{
    use EntityIdTrait;

    protected string $productOptionId;

    protected ?WarexoProductOptionEntity $productOption = null;

    protected ?string $mediaId;

    protected ?MediaEntity $media = null;

    protected ?string $colorHexCode;

    protected string $name;

    protected ?string $description;

    protected ?array $surcharge = null;

    public function getProductOptionId(): string
    {
        return $this->productOptionId;
    }

    public function setProductOptionId(string $productOptionId): void
    {
        $this->productOptionId = $productOptionId;
    }

    public function getProductOption(): ?WarexoProductOptionEntity
    {
        return $this->productOption;
    }

    public function setProductOption(WarexoProductOptionEntity $productOption): void
    {
        $this->productOption = $productOption;
    }

    public function getMediaId(): ?string
    {
        return $this->mediaId;
    }

    public function setMediaId(?string $mediaId): void
    {
        $this->mediaId = $mediaId;
    }

    public function getMedia(): ?MediaEntity
    {
        return $this->media;
    }

    public function setMedia(MediaEntity $media): void
    {
        $this->media = $media;
    }

    public function getSurcharge(): ?array
    {
        return $this->surcharge;
    }

    /**
     * @param array|null $surcharge
     */
    public function setSurcharge(array $surcharge): void
    {
        $this->surcharge = $surcharge;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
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

    public function getColorHexCode(): ?string
    {
        return $this->colorHexCode;
    }

    public function setColorHexCode(?string $colorHexCode): void
    {
        $this->colorHexCode = $colorHexCode;
    }
}
