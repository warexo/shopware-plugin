<?php declare(strict_types=1);

namespace Warexo\Extension\Content\Product;

use Shopware\Core\Content\Product\ProductDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityExtension;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Immutable;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Inherited;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Warexo\Core\Content\ProductOption\Aggregate\ProductProductOption\WarexoProductProductOptionDefinition;
use Warexo\Core\Content\ProductOption\WarexoProductOptionDefinition;

class ProductExtension extends EntityExtension
{
    public function extendFields(FieldCollection $collection): void
    {
        $collection->add(
            (new ManyToManyAssociationField(
                'warexoProductOptions',
                WarexoProductOptionDefinition::class,
                WarexoProductProductOptionDefinition::class,
                'product_id',
                'warexo_product_option_id'
            ))->addFlags(new Inherited(), new ApiAware())
        );

        $collection->add(
            (new OneToOneAssociationField('warexoExtension', 'id', 'product_id', ProductExtensionDefinition::class, true))->addFlags(new ApiAware())
        );
    }

    public function modifyFields(FieldCollection $collection): void
    {
        if (!class_exists(Immutable::class)) {
            return;
        }

        // Warexo must be able to correct the type of an existing product during synchronization.
        foreach ($collection as $field) {
            if ($field->getPropertyName() === 'type') {
                foreach ($field->getFlags() as $flag) {
                    if ($flag instanceof Immutable) {
                        $field->removeFlag($flag::class);
                    }
                }

                return;
            }
        }
    }

    public function getDefinitionClass(): string
    {
        return ProductDefinition::class;
    }

    public function getEntityName(): string
    {
        return ProductDefinition::ENTITY_NAME;
    }
}
