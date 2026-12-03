<?php declare(strict_types=1);

namespace Warexo\Service;

use Shopware\Core\Content\Seo\SeoUrl\SeoUrlCollection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\PrefixFilter;
use Shopware\Core\System\SalesChannel\Aggregate\SalesChannelDomain\SalesChannelDomainCollection;

class CanonicalUrlResolver
{
    /**
     * @param EntityRepository<SeoUrlCollection> $seoUrlRepository
     * @param EntityRepository<SalesChannelDomainCollection> $salesChannelDomainRepository
     */
    public function __construct(
        private readonly EntityRepository $seoUrlRepository,
        private readonly EntityRepository $salesChannelDomainRepository
    ) {
    }

    public function resolve(string $salesChannelId, string $path, Context $context, bool $secure): ?string
    {
        $seoCriteria = (new Criteria())->setLimit(1)->addFilter(
            new EqualsFilter('salesChannelId', $salesChannelId),
            new EqualsFilter('languageId', $context->getLanguageId()),
            new EqualsFilter('pathInfo', $path),
            new EqualsFilter('isCanonical', true),
            new EqualsFilter('isDeleted', false)
        );

        $seoUrl = $this->seoUrlRepository->search($seoCriteria, $context)->getEntities()->first();
        if ($seoUrl === null) {
            return null;
        }

        $domainCriteria = (new Criteria())->setLimit(1)->addFilter(
            new EqualsFilter('salesChannelId', $salesChannelId),
            new EqualsFilter('languageId', $context->getLanguageId()),
            new EqualsFilter('currencyId', $context->getCurrencyId()),
            new PrefixFilter('url', $secure ? 'https://' : 'http://')
        );

        $domain = $this->salesChannelDomainRepository->search($domainCriteria, $context)->getEntities()->first();

        return $domain === null ? null : rtrim($domain->getUrl(), '/') . '/' . ltrim($seoUrl->getSeoPathInfo(), '/');
    }
}
