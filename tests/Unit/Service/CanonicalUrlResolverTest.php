<?php declare(strict_types=1);

namespace Warexo\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Seo\SeoUrl\SeoUrlCollection;
use Shopware\Core\Content\Seo\SeoUrl\SeoUrlEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Aggregate\SalesChannelDomain\SalesChannelDomainCollection;
use Shopware\Core\System\SalesChannel\Aggregate\SalesChannelDomain\SalesChannelDomainEntity;
use Warexo\Service\CanonicalUrlResolver;

final class CanonicalUrlResolverTest extends TestCase
{
    public function testResolvesCanonicalPathForTargetChannelAndLanguage(): void
    {
        $context = Context::createDefaultContext();
        $channel = Uuid::randomHex();
        $route = '/detail/' . Uuid::randomHex();
        $seo = new SeoUrlEntity();
        $seo->setId(Uuid::randomHex());
        $seo->setSeoPathInfo('catalog/product');
        $domain = new SalesChannelDomainEntity();
        $domain->setId(Uuid::randomHex());
        $domain->setUrl('https://shop.example/en/');

        $seoRepository = $this->createMock(EntityRepository::class);
        $seoRepository->expects(static::once())->method('search')->with(
            static::callback(static function (Criteria $criteria) use ($channel, $context, $route): bool {
                $filters = [];
                foreach ($criteria->getFilters() as $filter) {
                    if ($filter instanceof EqualsFilter) {
                        $filters[$filter->getField()] = $filter->getValue();
                    }
                }

                return $filters === [
                    'salesChannelId' => $channel,
                    'languageId' => $context->getLanguageId(),
                    'pathInfo' => $route,
                    'isCanonical' => true,
                    'isDeleted' => false,
                ];
            }),
            $context
        )->willReturn(new EntitySearchResult('seo_url', 1, new SeoUrlCollection([$seo]), null, new Criteria(), $context));
        $domainRepository = $this->createMock(EntityRepository::class);
        $domainRepository->expects(static::once())->method('search')->willReturn(
            new EntitySearchResult('sales_channel_domain', 1, new SalesChannelDomainCollection([$domain]), null, new Criteria(), $context)
        );

        static::assertSame(
            'https://shop.example/en/catalog/product',
            (new CanonicalUrlResolver($seoRepository, $domainRepository))->resolve($channel, $route, $context, true)
        );
    }

    public function testMissingCanonicalPathLeavesExistingCanonicalUnchanged(): void
    {
        $context = Context::createDefaultContext();
        $seoRepository = $this->createMock(EntityRepository::class);
        $seoRepository->method('search')->willReturn(
            new EntitySearchResult('seo_url', 0, new SeoUrlCollection(), null, new Criteria(), $context)
        );
        $domainRepository = $this->createMock(EntityRepository::class);
        $domainRepository->expects(static::never())->method('search');

        static::assertNull((new CanonicalUrlResolver($seoRepository, $domainRepository))->resolve(Uuid::randomHex(), '/navigation/' . Uuid::randomHex(), $context, false));
    }
}
