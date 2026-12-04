<?php declare(strict_types=1);

namespace Warexo\Tests\Unit\Extension\Content\Product;

use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Choice;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Immutable;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Warexo\Extension\Content\Product\ProductExtension;

final class ProductExtensionTest extends TestCase
{
    public function testOnlyProductTypeLosesImmutability(): void
    {
        if (!class_exists(Immutable::class)) {
            static::markTestSkipped('The Immutable flag is not available in this Shopware version.');
        }

        $choice = new Choice(['physical', 'digital']);
        $type = (new StringField('type', 'type'))->addFlags(new ApiAware(), new Immutable(), $choice);
        $other = (new StringField('other', 'other'))->addFlags(new Immutable());
        $fields = new FieldCollection([$type, $other]);

        (new ProductExtension())->modifyFields($fields);

        static::assertFalse($type->is(Immutable::class));
        static::assertTrue($type->is(ApiAware::class));
        static::assertSame($choice, $type->getFlag(Choice::class));
        static::assertTrue($other->is(Immutable::class));
    }

    public function testOlderDefinitionsWithoutTypeAreUnaffected(): void
    {
        $fields = new FieldCollection();

        (new ProductExtension())->modifyFields($fields);

        static::assertCount(0, $fields);
    }
}
